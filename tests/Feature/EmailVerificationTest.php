<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class EmailVerificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_full_registration_verification_notice_email_sent_and_successful_verification(): void
    {
        Notification::fake();
        Event::fake([Verified::class]);

        // 1. Register a new user
        $response = $this->post(route('register.store'), [
            'name' => 'Real User',
            'email' => 'realuser@example.com',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
        ]);

        $response->assertRedirect(route('vehicles.index'));
        $this->assertAuthenticated();

        $user = User::where('email', 'realuser@example.com')->firstOrFail();
        $this->assertNull($user->email_verified_at);
        $this->assertFalse($user->hasVerifiedEmail());

        // 2. Unverified user visits verification notice page
        $noticeResponse = $this->actingAs($user)->get(route('verification.notice'));
        $noticeResponse->assertOk();
        $noticeResponse->assertSee('Verify your email');
        $noticeResponse->assertSee('Check your');
        $noticeResponse->assertSee('inbox.');

        // 3. Verify notification was sent to user's registered email
        Notification::assertSentTo($user, VerifyEmail::class, function (VerifyEmail $notification) use ($user) {
            $mail = $notification->toMail($user);

            return $mail->subject === 'Verify your email address'
                && ! empty($mail->actionUrl)
                && str_contains($mail->actionUrl, (string) $user->id)
                && str_contains($mail->actionUrl, sha1($user->getEmailForVerification()));
        });

        // 4. Open verification email & extract verification link
        $notification = new VerifyEmail();
        $mail = $notification->toMail($user);
        $verificationUrl = $mail->actionUrl;

        $this->assertNotEmpty($verificationUrl);

        // 5. Click verification link from email
        $verifyResponse = $this->actingAs($user)->get($verificationUrl);
        $verifyResponse->assertRedirect(route('parking.index'));
        $verifyResponse->assertSessionHas('success', 'Your email address has been verified.');

        // 6. Verify account is now verified in database
        $user->refresh();
        $this->assertNotNull($user->email_verified_at);
        $this->assertTrue($user->hasVerifiedEmail());

        Event::assertDispatched(Verified::class);

        // 7. Visiting verification notice after verification redirects away
        $subsequentNotice = $this->actingAs($user)->get(route('verification.notice'));
        $subsequentNotice->assertRedirect(route('parking.index'));
    }

    public function test_verification_email_builds_correct_mail_message_and_signed_url(): void
    {
        $user = User::factory()->unverified()->create([
            'email' => 'recipient@example.com',
        ]);

        $notification = new VerifyEmail();
        $mailMessage = $notification->toMail($user);

        $this->assertSame('Verify your email address', $mailMessage->subject);
        $this->assertSame('Verify Email Address', $mailMessage->actionText);

        $parsedUrl = parse_url($mailMessage->actionUrl);
        $this->assertArrayHasKey('query', $parsedUrl);
        parse_str($parsedUrl['query'], $queryParams);

        $this->assertArrayHasKey('expires', $queryParams);
        $this->assertArrayHasKey('signature', $queryParams);
        $this->assertGreaterThan(now()->timestamp, (int) $queryParams['expires']);
    }

    public function test_unverified_user_can_resend_verification_email(): void
    {
        Notification::fake();

        $user = User::factory()->unverified()->create();

        $response = $this->actingAs($user)->post(route('verification.send'));

        $response->assertRedirect();
        $response->assertSessionHas('status', 'verification-link-sent');

        Notification::assertSentTo($user, VerifyEmail::class);
    }

    public function test_verified_user_resending_verification_is_redirected_without_notification(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('verification.send'));

        $response->assertRedirect(route('parking.index'));
        Notification::assertNothingSent();
    }

    public function test_already_verified_user_clicking_valid_link_is_redirected(): void
    {
        $verifiedAt = Carbon::now()->subDays(2);
        $user = User::factory()->create([
            'email_verified_at' => $verifiedAt,
        ]);

        $verificationUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            ['id' => $user->id, 'hash' => sha1($user->email)]
        );

        $response = $this->actingAs($user)->get($verificationUrl);

        $response->assertRedirect(route('parking.index'));
        $user->refresh();
        $this->assertEquals($verifiedAt->timestamp, $user->email_verified_at->timestamp);
    }

    public function test_tampered_signature_cannot_verify_email(): void
    {
        $user = User::factory()->unverified()->create();

        $validUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            ['id' => $user->id, 'hash' => sha1($user->email)]
        );

        // Tamper with the signature
        $tamperedUrl = $validUrl.'invalid-tamper';

        $response = $this->actingAs($user)->get($tamperedUrl);

        $response->assertForbidden();
        $this->assertFalse($user->fresh()->hasVerifiedEmail());
        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_expired_verification_link_cannot_verify_email(): void
    {
        $user = User::factory()->unverified()->create();

        // Link that expired 15 minutes ago
        $expiredUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->subMinutes(15),
            ['id' => $user->id, 'hash' => sha1($user->email)]
        );

        $response = $this->actingAs($user)->get($expiredUrl);

        $response->assertForbidden();
        $this->assertFalse($user->fresh()->hasVerifiedEmail());
        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_tampered_hash_cannot_verify_email(): void
    {
        $user = User::factory()->unverified()->create();

        $tamperedHashUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            ['id' => $user->id, 'hash' => sha1('different-wrong-email@example.com')]
        );

        $response = $this->actingAs($user)->get($tamperedHashUrl);

        $response->assertForbidden();
        $this->assertFalse($user->fresh()->hasVerifiedEmail());
        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_user_cannot_verify_another_users_email(): void
    {
        $userA = User::factory()->unverified()->create();
        $userB = User::factory()->unverified()->create();

        $urlForUserA = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            ['id' => $userA->id, 'hash' => sha1($userA->email)]
        );

        // User B attempts to access User A's verification link
        $response = $this->actingAs($userB)->get($urlForUserA);

        $response->assertForbidden();
        $this->assertFalse($userA->fresh()->hasVerifiedEmail());
        $this->assertFalse($userB->fresh()->hasVerifiedEmail());
    }

    public function test_guest_cannot_verify_email_without_authentication(): void
    {
        $user = User::factory()->unverified()->create();

        $verificationUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            ['id' => $user->id, 'hash' => sha1($user->email)]
        );

        $response = $this->get($verificationUrl);

        $response->assertRedirect(route('login'));
        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }

    public function test_unsigned_direct_verification_request_is_forbidden(): void
    {
        $user = User::factory()->unverified()->create();

        // Directly hitting verify without signature
        $unsignedUrl = route('verification.verify', [
            'id' => $user->id,
            'hash' => sha1($user->email),
        ]);

        $response = $this->actingAs($user)->get($unsignedUrl);

        $response->assertForbidden();
        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }
}
