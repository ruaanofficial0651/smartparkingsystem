<?php

namespace App\Models;

use App\Events\SlotAvailabilityUpdated;
use Carbon\Carbon;
use Database\Factories\BookingFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Booking extends Model
{
    /** @use HasFactory<BookingFactory> */
    use HasFactory;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'hold_expires_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'entry_at' => 'datetime',
            'exit_at' => 'datetime',
            'hourly_rate' => 'decimal:2',
            'total_amount' => 'decimal:2',
            'overstay_amount' => 'decimal:2',
            'refund_amount' => 'decimal:2',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function slot(): BelongsTo
    {
        return $this->belongsTo(ParkingSlot::class, 'parking_slot_id');
    }

    /**
     * Release all expired 5-minute temporary slot holds.
     */
    public static function releaseExpiredHolds(): int
    {
        $expiredBookings = static::query()
            ->with('slot.location')
            ->where('status', 'holding')
            ->where('hold_expires_at', '<=', now())
            ->get();

        if ($expiredBookings->isEmpty()) {
            return 0;
        }

        $count = static::query()
            ->whereIn('id', $expiredBookings->pluck('id'))
            ->update([
                'status' => 'expired',
                'hold_expires_at' => null,
            ]);

        foreach ($expiredBookings as $eb) {
            if ($eb->slot) {
                SlotAvailabilityUpdated::forSlot($eb->slot, 'available', 'released');
            }
        }

        return $count;
    }

    /**
     * Calculate overstay minutes and extra charge based on spec rules.
     * Rounds overstay up to 15-minute blocks at facility hourly rate.
     *
     * @return array{minutes: int, amount: float}
     */
    public function calculateOverstay(?Carbon $exitTime = null): array
    {
        $exitTime = $exitTime ?? now();

        if ($exitTime->lte($this->ends_at)) {
            return [
                'minutes' => 0,
                'amount' => 0.00,
            ];
        }

        $overstayMinutes = (int) $this->ends_at->diffInMinutes($exitTime);

        // Based on specification example: Extra 13 mins -> rounded to 15 mins block at facility rate
        $billableMinutes = (int) (ceil($overstayMinutes / 15) * 15);
        $hourlyRate = (float) $this->hourly_rate;
        $overstayAmount = round(($billableMinutes / 60) * $hourlyRate, 2);

        return [
            'minutes' => $overstayMinutes,
            'amount' => $overstayAmount,
        ];
    }
}
