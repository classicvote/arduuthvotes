<?php

namespace Tests\Feature;

use App\Models\Election;
use App\Models\User;
use App\Notifications\LoginVerificationCodeNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\TestCase;

class UserLoginVerificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_password_login_sends_a_five_minute_email_code_before_authenticating(): void
    {
        $this->createOpenElection();
        $user = User::factory()->create([
            'email' => 'doctor@example.test',
            'password' => 'A-valid-password-for-the-member',
            'role' => 'voter',
            'must_change_password' => false,
            'password_changed_at' => now(),
        ]);
        Notification::fake();

        $this->post('/account/start', ['email' => $user->email])
            ->assertRedirect('/login');

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'A-valid-password-for-the-member',
        ]);

        $response->assertRedirect('/login/verify-code');
        $this->assertGuest();
        $this->assertSame(now()->addMinutes(5)->timestamp, session('login_code_expires_at'));
        Notification::assertSentTo($user, LoginVerificationCodeNotification::class, function (LoginVerificationCodeNotification $notification): bool {
            return strlen($notification->code) === 6 && ctype_digit($notification->code) && $notification->expiresInMinutes === 5;
        });
    }

    public function test_local_login_displays_a_verification_code_and_sends_the_email_notification(): void
    {
        $this->createOpenElection();
        config(['app.env' => 'local', 'mail.default' => 'log']);
        $user = User::factory()->create([
            'email' => 'mock-voter@example.test',
            'password' => 'A-valid-password-for-the-member',
            'role' => 'voter',
            'must_change_password' => false,
            'password_changed_at' => now(),
        ]);
        Notification::fake();

        $this->post('/account/start', ['email' => $user->email])
            ->assertRedirect('/login');

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'A-valid-password-for-the-member',
        ])->assertRedirect('/login/verify-code');

        $code = session('login_code_development');
        $this->assertIsString($code);
        $this->assertMatchesRegularExpression('/^\d{6}$/', $code);
        $this->assertTrue(Hash::check($code, session('login_code_hash')));
        Notification::assertSentTo($user, LoginVerificationCodeNotification::class);

        $this->get('/login/verify-code')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('auth/LoginVerification')
                ->where('developmentCode', $code));

        $this->post('/login/verify-code', ['code' => $code])
            ->assertRedirect('/election-rules');

        $this->assertAuthenticatedAs($user);
        $this->assertNull(session('login_code_development'));
    }

    public function test_nonlocal_login_still_requires_email_verification_configuration(): void
    {
        $this->createOpenElection();
        config(['app.env' => 'production', 'mail.default' => 'log']);
        $user = User::factory()->create([
            'email' => 'mock-voter@example.test',
            'password' => 'A-valid-password-for-the-member',
            'role' => 'voter',
            'must_change_password' => false,
            'password_changed_at' => now(),
        ]);

        $this->post('/account/start', ['email' => $user->email])
            ->assertRedirect('/login');

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'A-valid-password-for-the-member',
        ])->assertSessionHasErrors([
            'email' => 'Email verification is not configured. Please contact the election administrator.',
        ]);

        $this->assertGuest();
        $this->assertNull(session('login_code_development'));
    }

    public function test_invalid_voter_credentials_are_shown_on_the_login_page(): void
    {
        $this->createOpenElection();
        $user = User::factory()->create([
            'email' => 'doctor@example.test',
            'password' => 'A-valid-password-for-the-member',
            'role' => 'voter',
            'must_change_password' => false,
            'password_changed_at' => now(),
        ]);

        $this->post('/account/start', ['email' => $user->email])
            ->assertRedirect('/login');

        $this->from('/login')
            ->followingRedirects()
            ->post('/login', [
                'email' => 'doctor@example.test',
                'password' => 'incorrect-password',
            ])
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('auth/Login')
                ->where('errors.email', 'The credentials do not match an approved member account.'));
    }

    public function test_unverified_voter_cannot_access_the_login_page_or_request_a_login_code(): void
    {
        $this->createOpenElection();
        $user = User::factory()->unverified()->create([
            'email' => 'unverified@example.test',
            'password' => 'A-valid-password-for-the-member',
            'role' => 'voter',
            'password_changed_at' => null,
            'must_change_password' => true,
        ]);
        Notification::fake();

        $this->get('/login')->assertRedirect('/');

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'A-valid-password-for-the-member',
        ])->assertSessionHasErrors([
            'email' => 'Complete account setup using the password link sent to your email before signing in.',
        ]);

        $this->assertGuest();
        Notification::assertNothingSent();
    }

    public function test_valid_email_code_authenticates_the_voter_once(): void
    {
        $this->createOpenElection();
        $user = User::factory()->create([
            'email' => 'doctor@example.test',
            'password' => 'A-valid-password-for-the-member',
            'role' => 'voter',
            'must_change_password' => false,
            'password_changed_at' => now(),
        ]);
        Notification::fake();
        $this->post('/account/start', ['email' => $user->email])
            ->assertRedirect('/login');

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'A-valid-password-for-the-member',
        ])->assertRedirect('/login/verify-code');
        $code = null;
        Notification::assertSentTo($user, LoginVerificationCodeNotification::class, function (LoginVerificationCodeNotification $notification) use (&$code): bool {
            $code = $notification->code;

            return true;
        });

        $this->get('/login/verify-code')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('auth/LoginVerification')
                ->where('emailAddress', 'd*****@example.test'));

        $this->post('/login/verify-code', ['code' => $code])
            ->assertRedirect('/election-rules');
        $this->assertAuthenticatedAs($user);
        $this->assertNull(session('login_code_hash'));
    }

    public function test_email_code_expires_at_the_five_minute_boundary(): void
    {
        $this->createOpenElection();
        $user = User::factory()->create([
            'email' => 'doctor@example.test',
            'password' => 'A-valid-password-for-the-member',
            'role' => 'voter',
            'must_change_password' => false,
            'password_changed_at' => now(),
        ]);
        Notification::fake();
        $this->freezeTime();
        $this->post('/account/start', ['email' => $user->email])
            ->assertRedirect('/login');

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'A-valid-password-for-the-member',
        ])->assertRedirect('/login/verify-code');

        $this->travel(5)->minutes();
        $this->post('/login/verify-code', ['code' => '123456'])
            ->assertSessionHasErrors('code');

        $this->assertGuest();
    }

    public function test_wrong_email_code_does_not_authenticate(): void
    {
        $this->createOpenElection();
        $user = User::factory()->create([
            'email' => 'doctor@example.test',
            'password' => 'A-valid-password-for-the-member',
            'role' => 'voter',
            'must_change_password' => false,
            'password_changed_at' => now(),
        ]);
        Notification::fake();
        $this->post('/account/start', ['email' => $user->email])
            ->assertRedirect('/login');

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'A-valid-password-for-the-member',
        ])->assertRedirect('/login/verify-code');

        $this->post('/login/verify-code', ['code' => '000000'])
            ->assertSessionHasErrors('code');

        $this->assertGuest();
    }

    private function createOpenElection(): void
    {
        Election::query()->create([
            'id' => (string) Str::uuid(),
            'title' => 'Test Election',
            'year' => 2026,
            'opens_at' => now()->subMinute(),
            'closes_at' => now()->addHour(),
            'timezone' => 'Africa/Lagos',
            'ballot_version' => 'test-v1',
            'lifecycle' => 'open',
            'suspended' => false,
        ]);
    }
}
