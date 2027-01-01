<?php

namespace App\Services;

use App\Models\Booking;

class QrCodeService
{
    /**
     * Generate an HMAC signature for a booking pass.
     */
    public function signature(Booking $booking): string
    {
        return substr(hash_hmac('sha256', $booking->reference.'|'.$booking->parking_slot_id.'|'.$booking->vehicle_id, config('app.key', 'SmartParkSecretKey')), 0, 16);
    }

    /**
     * Verify the HMAC signature of a booking pass.
     */
    public function verifySignature(Booking $booking, string $signature): bool
    {
        return hash_equals($this->signature($booking), $signature);
    }

    public const ENCRYPTED_PAYLOAD_PREFIX = 'SP1:';

    private const ENCRYPTION_CONTEXT = 'smart-parking-qr-v1';

    /**
     * Encrypt the booking reference for use in a QR pass.
     */
    public function payload(Booking $booking): string
    {
        $nonce = random_bytes(SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
        $ciphertext = sodium_crypto_aead_xchacha20poly1305_ietf_encrypt(
            $booking->reference,
            self::ENCRYPTION_CONTEXT,
            $nonce,
            $this->encryptionKey()
        );
        $encodedPayload = rtrim(strtr(base64_encode($nonce.$ciphertext), '+/', '-_'), '=');

        return self::ENCRYPTED_PAYLOAD_PREFIX.$encodedPayload;
    }

    /**
     * Decrypt a QR token and return its booking reference.
     */
    public function decryptReference(string $payload): ?string
    {
        if (! str_starts_with($payload, self::ENCRYPTED_PAYLOAD_PREFIX)) {
            return null;
        }

        $encodedPayload = strtr(substr($payload, strlen(self::ENCRYPTED_PAYLOAD_PREFIX)), '-_', '+/');
        $paddingLength = strlen($encodedPayload) % 4;
        if ($paddingLength > 0) {
            $encodedPayload .= str_repeat('=', 4 - $paddingLength);
        }

        $decodedPayload = base64_decode($encodedPayload, true);
        $minimumLength = SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES
            + SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_ABYTES;

        if ($decodedPayload === false || strlen($decodedPayload) < $minimumLength) {
            return null;
        }

        $nonce = substr($decodedPayload, 0, SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
        $ciphertext = substr($decodedPayload, SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
        $reference = sodium_crypto_aead_xchacha20poly1305_ietf_decrypt(
            $ciphertext,
            self::ENCRYPTION_CONTEXT,
            $nonce,
            $this->encryptionKey()
        );

        return $reference === false || $reference === '' ? null : $reference;
    }

    private function encryptionKey(): string
    {
        return hash_hkdf('sha256', (string) config('app.key'), 32, self::ENCRYPTION_CONTEXT);
    }

    /**
     * Generate clean, standalone SVG QR Code string for given content.
     */
    public function generateSvg(string $text, int $size = 200, int $margin = 2): string
    {
        $matrix = $this->encodeToMatrix($text);
        $moduleCount = count($matrix);
        $totalSize = $moduleCount + ($margin * 2);

        $path = '';
        for ($r = 0; $r < $moduleCount; $r++) {
            for ($c = 0; $c < $moduleCount; $c++) {
                if ($matrix[$r][$c] === 1) {
                    $x = $c + $margin;
                    $y = $r + $margin;
                    $path .= "M{$x},{$y}h1v1h-1z ";
                }
            }
        }

        return sprintf(
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 %d %d" width="%d" height="%d" shape-rendering="crispEdges" aria-label="QR Code">'
            .'<rect width="100%%" height="100%%" fill="#ffffff"/>'
            .'<path fill="#000000" d="%s"/>'
            .'</svg>',
            $totalSize,
            $totalSize,
            $size,
            $size,
            trim($path)
        );
    }

    /**
     * Core QR Code Model 2 Matrix Encoder.
     * Supports Version 1 to 5 with Byte Mode and Level M Error Correction.
     *
     * @return array<int, array<int, int>>
     */
    public function encodeToMatrix(string $text): array
    {
        $data = array_values(unpack('C*', $text));
        $dataLen = count($data);

        // Version capacity table for Byte Mode, Level M (total bytes, data bytes, ec bytes per block, num blocks)
        $versions = [
            1 => ['size' => 21, 'data' => 16, 'ec' => 10, 'blocks' => 1, 'align' => []],
            2 => ['size' => 25, 'data' => 28, 'ec' => 16, 'blocks' => 1, 'align' => [18]],
            3 => ['size' => 29, 'data' => 44, 'ec' => 26, 'blocks' => 1, 'align' => [22]],
            4 => ['size' => 33, 'data' => 64, 'ec' => 18, 'blocks' => 2, 'align' => [26]],
            5 => ['size' => 37, 'data' => 86, 'ec' => 24, 'blocks' => 2, 'align' => [30]],
            6 => ['size' => 41, 'data' => 108, 'ec' => 16, 'blocks' => 4, 'align' => [34]],
            7 => ['size' => 45, 'data' => 124, 'ec' => 18, 'blocks' => 4, 'align' => [22, 38]],
        ];

        $verNum = 1;
        while ($verNum <= 7 && $versions[$verNum]['data'] < ($dataLen + 3)) {
            $verNum++;
        }

        if ($verNum > 7) {
            $verNum = 7;
        }

        $ver = $versions[$verNum];
        $matrixSize = $ver['size'];

        // 1. Bitstream generation (Byte mode: 0100 + 8-bit length + data)
        $bits = [0, 1, 0, 0];
        for ($i = 7; $i >= 0; $i--) {
            $bits[] = ($dataLen >> $i) & 1;
        }
        foreach ($data as $byte) {
            for ($i = 7; $i >= 0; $i--) {
                $bits[] = ($byte >> $i) & 1;
            }
        }

        // Terminator up to 4 bits
        $maxBits = $ver['data'] * 8;
        $termLen = min(4, $maxBits - count($bits));
        for ($i = 0; $i < $termLen; $i++) {
            $bits[] = 0;
        }

        // Pad to byte boundary
        while (count($bits) % 8 !== 0) {
            $bits[] = 0;
        }

        // Pad bytes (0xEC, 0x11)
        $padBytes = [0xEC, 0x11];
        $padIdx = 0;
        while (count($bits) < $maxBits) {
            $pb = $padBytes[$padIdx % 2];
            for ($i = 7; $i >= 0; $i--) {
                $bits[] = ($pb >> $i) & 1;
            }
            $padIdx++;
        }

        // Convert bits to data codewords
        $dataCodewords = [];
        for ($i = 0; $i < count($bits); $i += 8) {
            $val = 0;
            for ($b = 0; $b < 8; $b++) {
                $val = ($val << 1) | $bits[$i + $b];
            }
            $dataCodewords[] = $val;
        }

        // 2. Block division and Reed-Solomon EC calculation
        $numBlocks = $ver['blocks'];
        $ecPerBlock = $ver['ec'];
        $bytesPerBlock = (int) ($ver['data'] / $numBlocks);

        $dataBlocks = [];
        $ecBlocks = [];

        for ($b = 0; $b < $numBlocks; $b++) {
            $start = $b * $bytesPerBlock;
            $blockData = array_slice($dataCodewords, $start, $bytesPerBlock);
            $dataBlocks[] = $blockData;
            $ecBlocks[] = $this->calculateReedSolomon($blockData, $ecPerBlock);
        }

        // Interleave codewords
        $finalCodewords = [];
        for ($i = 0; $i < $bytesPerBlock; $i++) {
            for ($b = 0; $b < $numBlocks; $b++) {
                if ($i < count($dataBlocks[$b])) {
                    $finalCodewords[] = $dataBlocks[$b][$i];
                }
            }
        }
        for ($i = 0; $i < $ecPerBlock; $i++) {
            for ($b = 0; $b < $numBlocks; $b++) {
                $finalCodewords[] = $ecBlocks[$b][$i];
            }
        }

        // 3. Matrix construction
        $matrix = array_fill(0, $matrixSize, array_fill(0, $matrixSize, null));
        $reserved = array_fill(0, $matrixSize, array_fill(0, $matrixSize, false));

        // Finder patterns
        $this->placeFinder($matrix, $reserved, 0, 0);
        $this->placeFinder($matrix, $reserved, $matrixSize - 7, 0);
        $this->placeFinder($matrix, $reserved, 0, $matrixSize - 7);

        // Timing patterns
        for ($i = 8; $i < $matrixSize - 8; $i++) {
            $val = ($i % 2 === 0) ? 1 : 0;
            $matrix[6][$i] = $val;
            $reserved[6][$i] = true;
            $matrix[$i][6] = $val;
            $reserved[$i][6] = true;
        }

        // Alignment patterns
        foreach ($ver['align'] as $alignRow) {
            foreach ($ver['align'] as $alignCol) {
                if ($matrix[$alignRow][$alignCol] === null) {
                    $this->placeAlignment($matrix, $reserved, $alignRow - 2, $alignCol - 2);
                }
            }
        }

        // Dark module
        $matrix[$matrixSize - 8][8] = 1;
        $reserved[$matrixSize - 8][8] = true;

        // Reserve format info areas around finders
        for ($i = 0; $i < 9; $i++) {
            $reserved[8][$i] = true;
            $reserved[$i][8] = true;
        }
        for ($i = $matrixSize - 8; $i < $matrixSize; $i++) {
            $reserved[8][$i] = true;
            $reserved[$i][8] = true;
        }

        // 4. Place data bits
        $dataBits = [];
        foreach ($finalCodewords as $cw) {
            for ($b = 7; $b >= 0; $b--) {
                $dataBits[] = ($cw >> $b) & 1;
            }
        }

        $bitIdx = 0;
        $numBits = count($dataBits);
        $dir = -1; // up
        $col = $matrixSize - 1;

        while ($col > 0) {
            if ($col === 6) {
                $col--;
            }
            $row = ($dir === -1) ? $matrixSize - 1 : 0;

            for ($r = 0; $r < $matrixSize; $r++) {
                $currRow = ($dir === -1) ? ($matrixSize - 1 - $r) : $r;

                for ($c = 0; $c < 2; $c++) {
                    $currCol = $col - $c;
                    if (! $reserved[$currRow][$currCol]) {
                        $bit = ($bitIdx < $numBits) ? $dataBits[$bitIdx++] : 0;
                        // Mask 0: (row + col) % 2 == 0
                        if (($currRow + $currCol) % 2 === 0) {
                            $bit ^= 1;
                        }
                        $matrix[$currRow][$currCol] = $bit;
                    }
                }
            }
            $dir = -$dir;
            $col -= 2;
        }

        // 5. Place Format Info (Level M = 00, Mask 0 = 000 -> 0b00000 -> BCH 15,5 = 0b101010000010010)
        $formatBits = [1, 0, 1, 0, 1, 0, 0, 0, 0, 0, 1, 0, 0, 1, 0];

        // Around top-left finder
        $matrix[8][0] = $formatBits[0];
        $matrix[8][1] = $formatBits[1];
        $matrix[8][2] = $formatBits[2];
        $matrix[8][3] = $formatBits[3];
        $matrix[8][4] = $formatBits[4];
        $matrix[8][5] = $formatBits[5];
        $matrix[8][7] = $formatBits[6];
        $matrix[8][8] = $formatBits[7];
        $matrix[7][8] = $formatBits[8];
        $matrix[5][8] = $formatBits[9];
        $matrix[4][8] = $formatBits[10];
        $matrix[3][8] = $formatBits[11];
        $matrix[2][8] = $formatBits[12];
        $matrix[1][8] = $formatBits[13];
        $matrix[0][8] = $formatBits[14];

        // Along top-right and bottom-left finders
        for ($i = 0; $i < 7; $i++) {
            $matrix[$matrixSize - 1 - $i][8] = $formatBits[$i];
        }
        for ($i = 0; $i < 8; $i++) {
            $matrix[8][$matrixSize - 8 + $i] = $formatBits[7 + $i];
        }

        return $matrix;
    }

    private function placeFinder(array &$matrix, array &$reserved, int $r0, int $c0): void
    {
        for ($r = -1; $r <= 7; $r++) {
            for ($c = -1; $c <= 7; $c++) {
                $row = $r0 + $r;
                $col = $c0 + $c;
                if ($row >= 0 && $row < count($matrix) && $col >= 0 && $col < count($matrix)) {
                    if ($r >= 0 && $r <= 6 && $c >= 0 && $c <= 6) {
                        $isBlack = ($r === 0 || $r === 6 || $c === 0 || $c === 6 || ($r >= 2 && $r <= 4 && $c >= 2 && $c <= 4));
                        $matrix[$row][$col] = $isBlack ? 1 : 0;
                    } else {
                        $matrix[$row][$col] = 0; // White separator
                    }
                    $reserved[$row][$col] = true;
                }
            }
        }
    }

    private function placeAlignment(array &$matrix, array &$reserved, int $r0, int $c0): void
    {
        for ($r = 0; $r < 5; $r++) {
            for ($c = 0; $c < 5; $c++) {
                $row = $r0 + $r;
                $col = $c0 + $c;
                $isBlack = ($r === 0 || $r === 4 || $c === 0 || $c === 4 || ($r === 2 && $c === 2));
                $matrix[$row][$col] = $isBlack ? 1 : 0;
                $reserved[$row][$col] = true;
            }
        }
    }

    /**
     * Reed-Solomon Error Correction Code Generator over GF(256).
     *
     * @param  array<int, int>  $data
     * @return array<int, int>
     */
    private function calculateReedSolomon(array $data, int $ecCount): array
    {
        $exp = array_fill(0, 512, 0);
        $log = array_fill(0, 256, 0);
        $x = 1;
        for ($i = 0; $i < 255; $i++) {
            $exp[$i] = $x;
            $log[$x] = $i;
            $x <<= 1;
            if ($x & 0x100) {
                $x ^= 0x11D;
            }
        }
        for ($i = 255; $i < 512; $i++) {
            $exp[$i] = $exp[$i - 255];
        }

        // Generator polynomial
        $poly = [1];
        for ($i = 0; $i < $ecCount; $i++) {
            $next = array_fill(0, count($poly) + 1, 0);
            $factor = $exp[$i];
            for ($j = 0; $j < count($poly); $j++) {
                $next[$j] ^= $poly[$j];
                if ($poly[$j] !== 0 && $factor !== 0) {
                    $next[$j + 1] ^= $exp[$log[$poly[$j]] + $log[$factor]];
                }
            }
            $poly = $next;
        }

        // Polynomial division
        $remainder = array_fill(0, $ecCount, 0);
        foreach ($data as $byte) {
            $factor = $byte ^ $remainder[0];
            array_shift($remainder);
            $remainder[] = 0;
            if ($factor !== 0) {
                for ($i = 0; $i < $ecCount; $i++) {
                    $p = $poly[$i + 1];
                    if ($p !== 0) {
                        $remainder[$i] ^= $exp[$log[$p] + $log[$factor]];
                    }
                }
            }
        }

        return $remainder;
    }
}
