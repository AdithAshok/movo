<?php

namespace Tests\Feature\Identity;

use App\Domain\Identity\Models\LoginEvent;
use App\Domain\Identity\Models\User;
use App\Domain\Tenancy\CurrentOrganization;
use App\Domain\Tenancy\Models\Branch;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    private function registration(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Asha Menon',
            'email' => 'Asha@Example.com',
            'phone' => '98470 12345',
            'organization_name' => 'Hill Route Holidays',
            'state_code' => '32',
            'password' => 'correct-horse-9',
            'password_confirmation' => 'correct-horse-9',
        ], $overrides);
    }

    public function test_registration_creates_user_organisation_and_membership(): void
    {
        Notification::fake();

        $this->post('/register', $this->registration())->assertRedirect('/');

        $user = User::sole();
        $this->assertSame('asha@example.com', $user->email);
        $this->assertSame('+919847012345', $user->phone);
        $this->assertAuthenticatedAs($user);

        $organization = $user->organizations()->sole();
        $this->assertSame('Hill Route Holidays', $organization->name);
        $this->assertSame('32', $organization->state_code);
        $this->assertSame('Asia/Kolkata', $organization->fresh()->timezone);
        $this->assertSame('INR', $organization->fresh()->currency);
        $this->assertSame('active', $organization->pivot->status);

        $branch = app(CurrentOrganization::class)->runAs($organization, fn () => Branch::sole());
        $this->assertSame('Head office', $branch->name);
        $this->assertTrue($branch->is_head_office);
        $this->assertSame('32', $branch->state_code);

        Notification::assertSentTo($user, VerifyEmail::class);
    }

    public function test_registration_rejects_bad_or_taken_mobile_numbers_and_unknown_states(): void
    {
        $this->post('/register', $this->registration(['phone' => '12345', 'state_code' => '99']))
            ->assertSessionHasErrors(['phone', 'state_code']);

        User::factory()->create(['phone' => '+919847012345']);
        $this->post('/register', $this->registration(['phone' => '+91 98470 12345']))
            ->assertSessionHasErrors(['phone' => 'This mobile number is already registered.']);

        $this->assertGuest();
    }

    public function test_unverified_users_are_sent_to_the_verification_page(): void
    {
        $this->actingAs(User::factory()->unverified()->create())
            ->get('/')->assertRedirect('/email/verify');
    }

    public function test_login_with_email_or_mobile_number_in_any_format(): void
    {
        $user = User::factory()->create(['email' => 'owner@example.com', 'phone' => '+919847012345']);

        foreach (['OWNER@example.com', '9847012345', '+91 98470-12345', '09847012345'] as $login) {
            $this->post('/login', ['login' => $login, 'password' => 'password'])->assertRedirect('/');
            $this->assertAuthenticatedAs($user);
            $this->post('/logout');
        }

        $this->assertSame(4, LoginEvent::where('user_id', $user->id)->where('event', 'login')->count());
        $this->assertSame(4, LoginEvent::where('user_id', $user->id)->where('event', 'logout')->count());
    }

    public function test_failed_logins_are_recorded_and_throttled_after_five_attempts(): void
    {
        User::factory()->create(['email' => 'owner@example.com']);

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['login' => 'owner@example.com', 'password' => 'wrong'])->assertSessionHasErrors('login');
        }
        $this->post('/login', ['login' => 'owner@example.com', 'password' => 'wrong'])->assertStatus(429);

        $this->assertGuest();
        $this->assertSame(5, LoginEvent::where('event', 'failed')->where('identifier', 'owner@example.com')->count());
    }

    public function test_password_reset_by_email(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'owner@example.com']);

        $this->post('/forgot-password', ['email' => 'owner@example.com'])->assertSessionHas('status');

        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) {
            $this->post('/reset-password', [
                'token' => $notification->token,
                'email' => 'owner@example.com',
                'password' => 'new-password-42',
                'password_confirmation' => 'new-password-42',
            ])->assertRedirect('/login');

            return true;
        });

        $this->post('/login', ['login' => 'owner@example.com', 'password' => 'new-password-42']);
        $this->assertAuthenticatedAs($user);
    }

    public function test_passwords_shorter_than_ten_characters_are_rejected(): void
    {
        $this->post('/register', $this->registration(['password' => 'short-9', 'password_confirmation' => 'short-9']))
            ->assertSessionHasErrors('password');
    }

    public function test_two_factor_setup_and_sign_in_challenge(): void
    {
        $user = User::factory()->create(['email' => 'owner@example.com']);
        $google2fa = new Google2FA;

        $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()])
            ->post('/user/two-factor-authentication')->assertRedirect();
        $secret = decrypt($user->fresh()->two_factor_secret);

        $this->post('/user/confirmed-two-factor-authentication', ['code' => $google2fa->getCurrentOtp($secret)])
            ->assertSessionHas('status', 'two-factor-authentication-confirmed');
        $this->assertNotNull($user->fresh()->two_factor_confirmed_at);
        $this->post('/logout');

        $this->post('/login', ['login' => 'owner@example.com', 'password' => 'password'])
            ->assertRedirect('/two-factor-challenge');
        $this->assertGuest();

        // Fortify refuses to reuse the OTP already spent on confirmation (replay protection), so sign in with a recovery code.
        $this->post('/two-factor-challenge', ['code' => $google2fa->getCurrentOtp($secret)])->assertSessionHasErrors('code');
        $recoveryCode = $user->fresh()->recoveryCodes()[0];
        $this->post('/two-factor-challenge', ['recovery_code' => $recoveryCode])->assertRedirect('/');
        $this->assertAuthenticatedAs($user);
        $this->assertNotContains($recoveryCode, $user->fresh()->recoveryCodes());
    }

    public function test_security_page_lists_sign_in_history(): void
    {
        $this->signInWithOrganization(['email' => 'owner@example.com']);
        $this->post('/logout');
        $this->post('/login', ['login' => 'owner@example.com', 'password' => 'password']);

        $this->get('/account/security')->assertOk()->assertSee('Signed in')->assertSee('Change password');

        $this->post('/logout');
        $this->get('/account/security')->assertRedirect('/login');
    }
}
