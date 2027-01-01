<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Auth\Events\Registered;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class AuthAndProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_creates_user_and_dispatches_registered_event(): void
    {
        Event::fake([Registered::class]);

        $response = $this->post(route('register.store'), [
            'name' => 'Test Driver',
            'email' => 'driver@example.com',
            'password' => 'SecurePass123!',
            'password_confirmation' => 'SecurePass123!',
        ]);

        $response->assertRedirect(route('vehicles.index'));
        $this->assertAuthenticated();

        $this->assertDatabaseHas('users', [
            'name' => 'Test Driver',
            'email' => 'driver@example.com',
            'role' => 'customer',
        ]);

        Event::assertDispatched(Registered::class);
    }

    public function test_email_verification_notice_rendered_for_unverified_user(): void
    {
        $user = User::factory()->unverified()->create();

        $response = $this->actingAs($user)->get(route('verification.notice'));

        $response->assertOk();
        $response->assertSee('Verify your email');
    }

    public function test_user_can_verify_email(): void
    {
        $user = User::factory()->unverified()->create();

        $verificationUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            ['id' => $user->id, 'hash' => sha1($user->email)]
        );

        $response = $this->actingAs($user)->get($verificationUrl);

        $response->assertRedirect(route('parking.index'));
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
    }

    public function test_user_can_request_password_reset_link(): void
    {
        $user = User::factory()->create(['email' => 'user@example.com']);

        $response = $this->post(route('password.email'), [
            'email' => 'user@example.com',
        ]);

        $response->assertSessionHas('status');
    }

    public function test_user_can_reset_password_with_valid_token(): void
    {
        $user = User::factory()->create(['email' => 'user@example.com']);
        $token = Password::createToken($user);

        $response = $this->post(route('password.update'), [
            'token' => $token,
            'email' => 'user@example.com',
            'password' => 'NewPassword123!',
            'password_confirmation' => 'NewPassword123!',
        ]);

        $response->assertRedirect(route('login'));
        $this->assertTrue(Hash::check('NewPassword123!', $user->fresh()->password));
    }

    public function test_user_can_view_and_update_profile(): void
    {
        $user = User::factory()->create([
            'name' => 'Old Name',
            'email' => 'old@example.com',
        ]);

        $response = $this->actingAs($user)->get(route('profile.edit'));
        $response->assertOk();
        $response->assertSee('Old Name');

        $updateResponse = $this->actingAs($user)->patch(route('profile.update'), [
            'name' => 'New Name',
            'email' => 'old@example.com',
        ]);

        $updateResponse->assertRedirect(route('profile.edit'));
        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'name' => 'New Name',
            'email' => 'old@example.com',
        ]);
    }

    public function test_changing_email_resets_email_verification(): void
    {
        $user = User::factory()->create([
            'email' => 'verified@example.com',
            'email_verified_at' => now(),
        ]);

        $response = $this->actingAs($user)->patch(route('profile.update'), [
            'name' => $user->name,
            'email' => 'newaddress@example.com',
        ]);

        $response->assertRedirect(route('profile.edit'));
        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_user_can_update_password(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('CurrentPassword123!'),
        ]);

        $response = $this->actingAs($user)->put(route('profile.password'), [
            'current_password' => 'CurrentPassword123!',
            'password' => 'BrandNewPassword123!',
            'password_confirmation' => 'BrandNewPassword123!',
        ]);

        $response->assertRedirect(route('profile.edit'));
        $this->assertTrue(Hash::check('BrandNewPassword123!', $user->fresh()->password));
    }

    public function test_user_cannot_update_password_with_incorrect_current_password(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('CurrentPassword123!'),
        ]);

        $response = $this->actingAs($user)->put(route('profile.password'), [
            'current_password' => 'WrongPassword123!',
            'password' => 'BrandNewPassword123!',
            'password_confirmation' => 'BrandNewPassword123!',
        ]);

        $response->assertSessionHasErrors('current_password');
        $this->assertTrue(Hash::check('CurrentPassword123!', $user->fresh()->password));
    }

    public function test_user_can_edit_and_update_vehicle(): void
    {
        $user = User::factory()->create();
        $vehicle = Vehicle::factory()->create([
            'user_id' => $user->id,
            'registration' => 'WB01AB1111',
            'type' => 'car',
            'model' => 'Sedan',
            'color' => 'White',
            'is_ev' => false,
        ]);

        $editPage = $this->actingAs($user)->get(route('vehicles.edit', $vehicle));
        $editPage->assertOk();
        $editPage->assertSee('WB01AB1111');

        $updateResponse = $this->actingAs($user)->patch(route('vehicles.update', $vehicle), [
            'registration' => 'WB01AB9999',
            'type' => 'suv',
            'model' => 'Electric SUV',
            'color' => 'Black',
            'is_ev' => '1',
        ]);

        $updateResponse->assertRedirect(route('vehicles.index'));
        $this->assertDatabaseHas('vehicles', [
            'id' => $vehicle->id,
            'registration' => 'WB01AB9999',
            'type' => 'suv',
            'model' => 'Electric SUV',
            'color' => 'Black',
            'is_ev' => true,
        ]);
    }

    public function test_user_cannot_edit_another_users_vehicle(): void
    {
        $user1 = User::factory()->create();
        $user2 = User::factory()->create();
        $vehicle = Vehicle::factory()->create(['user_id' => $user1->id]);

        $response = $this->actingAs($user2)->get(route('vehicles.edit', $vehicle));
        $response->assertNotFound();

        $updateResponse = $this->actingAs($user2)->patch(route('vehicles.update', $vehicle), [
            'registration' => 'WB01HACK01',
            'type' => 'car',
        ]);
        $updateResponse->assertNotFound();
    }
}
