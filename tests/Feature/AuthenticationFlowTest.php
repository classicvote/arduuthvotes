<?php

namespace Tests\Feature;

use App\Models\Election;
use App\Models\User;
use App\Notifications\LoginVerificationCodeNotification;
use App\Notifications\PasswordResetLinkNotification;
use Database\Seeders\SyntheticUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class AuthenticationFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_first_time_voter_completes_email_password_setup_and_verifies_login_before_ballot(): void
    {
        $this->createElection(now()->addHour());
        Notification::fake();
        $user = User::factory()->unverified()->create([
            'member_id' => 'ARD-TEST-LOGIN-001',
            'email' => 'first-vote@example.test',
            'first_name' => 'First',
            'role' => 'voter',
            'email_verified_at' => null,
            'must_change_password' => true,
            'password_changed_at' => null,
        ]);
        $resetToken = null;

        $this->post('/account/start', ['email' => $user->email])
            ->assertRedirect('/')
            ->assertSessionHas(
                'welcome_notice',
                'Welcome, Dr. First. A password reset link has been sent to first-vote@example.test. Use the link to set your password and complete your account.',
            );

        Notification::assertSentTo($user, PasswordResetLinkNotification::class, function (PasswordResetLinkNotification $notification) use (&$resetToken): bool {
            $resetToken = $notification->token;

            return true;
        });
        $this->assertIsString($resetToken);
        $this->assertSame(5, config('auth.passwords.users.expire'));
        $this->assertTrue(Password::broker()->tokenExists($user, $resetToken));

        $this->get(route('password.reset', ['token' => $resetToken, 'email' => $user->email]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('auth/PasswordReset')
                ->where('email', $user->email)
                ->where('validToken', true));

        $newPassword = 'A-new-secure-password-2026';
        $this->post('/reset-password', [
            'email' => $user->email,
            'token' => $resetToken,
            'password' => $newPassword,
            'password_confirmation' => $newPassword,
        ])->assertRedirect('/password-updated');

        $user->refresh();
        $this->assertTrue(Hash::check($newPassword, $user->password));
        $this->assertNotNull($user->email_verified_at);
        $this->assertFalse((bool) $user->must_change_password);
        $this->assertNotNull($user->password_changed_at);
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $user->email]);

        $this->get('/password-updated')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('auth/PasswordUpdated'));
        $this->get('/login')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('auth/Login')
                ->where('email', $user->email));

        $this->post('/login', [
            'email' => $user->email,
            'password' => $newPassword,
        ])->assertRedirect('/login/verify-code');
        $code = null;
        Notification::assertSentTo($user, LoginVerificationCodeNotification::class, function (LoginVerificationCodeNotification $notification) use (&$code): bool {
            $code = $notification->code;

            return true;
        });
        $this->assertIsString($code);

        $this->get('/login/verify-code')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('auth/LoginVerification')
                ->where('emailAddress', 'f*********@example.test'));

        $this->post('/login/verify-code', ['code' => $code])
            ->assertRedirect('/election-rules');
        $this->assertAuthenticatedAs($user);

        $this->get('/election-rules')->assertOk();
        $this->get('/ballot')->assertRedirect('/election-rules');
        $this->post('/election-rules/accept')
            ->assertRedirect('/ballot')
            ->assertSessionHas('election_rules_acknowledged', true);

        $ballotPage = $this->get('/ballot')->assertOk();
        $this->assertSame('election/Ballot', $ballotPage->inertiaPage()['component']);
    }

    public function test_seeded_demo_voter_must_complete_email_setup_before_signing_in(): void
    {
        $this->createElection(now()->addHour());
        $this->seed(SyntheticUserSeeder::class);
        $user = User::query()->where('email', 'voter1@example.test')->firstOrFail();
        Notification::fake();

        $this->assertTrue((bool) $user->must_change_password);
        $this->assertNull($user->email_verified_at);
        $this->assertNull($user->password_changed_at);

        $this->get('/login')->assertRedirect('/');
        $this->post('/account/start', ['email' => $user->email])
            ->assertRedirect('/')
            ->assertSessionHas('welcome_notice');

        Notification::assertSentTo($user, PasswordResetLinkNotification::class);
    }

    public function test_requests_on_a_noncanonical_host_redirect_to_the_configured_host(): void
    {
        config(['app.url' => 'http://127.0.0.1:8011']);

        $this->get('http://localhost:8011/ballot?position=legacy-position')
            ->assertStatus(307)
            ->assertRedirect('http://127.0.0.1:8011/ballot?position=legacy-position');
    }

    public function test_submitted_voter_who_logs_out_and_back_in_is_redirected_to_results_status(): void
    {
        $this->freezeTime();
        $election = $this->createElection(now()->addHour());
        $user = User::factory()->create([
            'member_id' => 'ARD-TEST-LOGIN-002',
            'email' => 'submitted-voter@example.test',
            'role' => 'voter',
            'password' => Hash::make('A-valid-password-2026'),
            'must_change_password' => false,
            'password_changed_at' => now(),
        ]);
        $election->participations()->create([
            'id' => (string) Str::uuid(),
            'user_id' => $user->id,
            'acknowledgement' => (string) Str::uuid(),
            'status' => 'submitted',
            'submitted_at' => now(),
        ]);

        $this->actingAs($user)
            ->post('/logout')
            ->assertRedirect('/');
        $this->assertGuest();

        $this->signInWithEmailCode($user, 'A-valid-password-2026')
            ->assertRedirect('/results/status');

        $this->get('/setup-password')->assertRedirect('/results/status');
        $this->get('/election-rules')->assertRedirect('/results/status');
        $this->post('/election-rules/accept')->assertRedirect('/results/status');
        $this->get('/ballot')->assertRedirect('/results/status');
        $this->get('/review')->assertRedirect('/results/status');
        $this->get('/success')->assertRedirect('/results/status');
    }

    public function test_election_rules_are_shown_again_after_each_successful_login(): void
    {
        $this->freezeTime();
        $this->createElection(now()->addHour());
        $user = User::factory()->create([
            'member_id' => 'ARD-TEST-LOGIN-RULES',
            'email' => 'rules-voter@example.test',
            'role' => 'voter',
            'password' => Hash::make('A-valid-password-2026'),
            'email_verified_at' => now(),
            'must_change_password' => false,
            'password_changed_at' => now(),
        ]);

        $this->signInWithEmailCode($user, 'A-valid-password-2026')
            ->assertRedirect('/election-rules');
        $this->post('/election-rules/accept')->assertRedirect('/ballot');
        $this->post('/logout')->assertRedirect('/');

        $this->signInWithEmailCode($user, 'A-valid-password-2026')
            ->assertRedirect('/election-rules');
        $this->get('/election-rules')->assertOk();
    }

    public function test_closed_election_login_and_ballot_routes_go_to_results(): void
    {
        $this->freezeTime();
        $this->createElection(now()->subMinute());
        $user = User::factory()->create([
            'member_id' => 'ARD-TEST-LOGIN-003',
            'email' => 'closed-poll-voter@example.test',
            'role' => 'voter',
            'password' => Hash::make('A-valid-password-2026'),
            'must_change_password' => false,
            'password_changed_at' => now(),
        ]);

        $this->signInWithEmailCode($user, 'A-valid-password-2026')
            ->assertRedirect('/results');

        $this->get('/setup-password')->assertRedirect('/results');
        $this->get('/election-rules')->assertRedirect('/results');
        $this->post('/election-rules/accept')->assertRedirect('/results');
        $this->get('/ballot')->assertRedirect('/results');
        $this->get('/review')->assertRedirect('/results');
        $this->get('/success')->assertRedirect('/results');
        $this->get('/results/status')->assertRedirect('/results');

        $resultsPage = $this->get('/results')->assertOk();
        $this->assertTrue($resultsPage->inertiaPage()['clearHistory']);
    }

    private function createElection(\DateTimeInterface $closesAt): Election
    {
        return Election::query()->create([
            'id' => (string) Str::uuid(),
            'title' => 'Test Election',
            'year' => 2026,
            'opens_at' => now()->subMinute(),
            'closes_at' => $closesAt,
            'timezone' => 'Africa/Lagos',
            'ballot_version' => 'test-v1',
            'lifecycle' => 'open',
            'suspended' => false,
        ]);
    }

    private function signInWithEmailCode(User $user, string $password): TestResponse
    {
        Notification::fake();

        $this->post('/account/start', ['email' => $user->email])
            ->assertRedirect('/login');

        $this->post('/login', [
            'email' => $user->email,
            'password' => $password,
        ])->assertRedirect('/login/verify-code');

        $code = null;
        Notification::assertSentTo(
            $user,
            LoginVerificationCodeNotification::class,
            function (LoginVerificationCodeNotification $notification) use (&$code): bool {
                $code = $notification->code;

                return true;
            },
        );
        $this->assertIsString($code);

        return $this->post('/login/verify-code', ['code' => $code]);
    }
}
