<?php

namespace Tests\Feature;

use App\Models\Election;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\TestCase;

class VoterSignInRateLimitTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'A-valid-password-for-the-member';

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.env' => 'local', 'mail.default' => 'log']);
        Notification::fake();
        $this->createOpenElection();
    }

    public function test_many_voters_on_one_shared_network_can_sign_in_within_a_minute(): void
    {
        foreach (range(1, 8) as $number) {
            $voter = $this->createVoter("ward-voter-{$number}@example.test");

            $this->startSignIn($voter);
            $this->post('/login/verify-code', ['code' => session('login_code_development')])
                ->assertRedirect('/election-rules');
            $this->assertAuthenticatedAs($voter);

            $this->post('/logout');
            $this->flushSession();
        }
    }

    public function test_a_code_allows_five_wrong_guesses_before_a_new_sign_in_is_required(): void
    {
        $voter = $this->createVoter('guess@example.test');
        $this->startSignIn($voter);
        $code = session('login_code_development');
        $wrongCode = $code === '000000' ? '111111' : '000000';

        foreach (range(1, 4) as $attempt) {
            $this->post('/login/verify-code', ['code' => $wrongCode])
                ->assertSessionHasErrors(['code' => 'The verification code is invalid or has expired. Sign in again to request another code.']);
        }

        $this->post('/login/verify-code', ['code' => $wrongCode])
            ->assertSessionHasErrors(['code' => 'Too many incorrect codes. Sign in again to receive a new verification code.']);
        $this->assertNull(session('login_code_hash'));

        $this->post('/login/verify-code', ['code' => $code])->assertSessionHasErrors('code');
        $this->assertGuest();

        $this->startSignIn($voter);
        $this->post('/login/verify-code', ['code' => session('login_code_development')])
            ->assertRedirect('/election-rules');
        $this->assertAuthenticatedAs($voter);
    }

    public function test_repeated_attempts_for_one_member_get_a_friendly_wait_message_instead_of_an_error_page(): void
    {
        $this->freezeTime();
        $voter = $this->createVoter('busy@example.test');
        $this->post('/account/start', ['email' => $voter->email])->assertRedirect('/login');

        foreach (range(1, 10) as $attempt) {
            $this->from('/login')->post('/login', ['email' => $voter->email, 'password' => 'wrong-password'])
                ->assertSessionHasErrors('email');
        }

        $response = $this->from('/login')->post('/login', ['email' => $voter->email, 'password' => self::PASSWORD]);

        $response->assertRedirect('/login')
            ->assertSessionHasErrors(['email' => 'Too many attempts. Please wait 60 seconds and try again.']);
        $this->assertNull(session('_old_input.password'));
        $this->assertGuest();
    }

    public function test_one_members_limit_does_not_block_other_voters_on_the_same_network(): void
    {
        $blocked = $this->createVoter('blocked@example.test');
        $this->post('/account/start', ['email' => $blocked->email]);
        foreach (range(1, 11) as $attempt) {
            $this->from('/login')->post('/login', ['email' => $blocked->email, 'password' => 'wrong-password']);
        }
        $this->flushSession();

        $colleague = $this->createVoter('colleague@example.test');
        $this->startSignIn($colleague);
        $this->post('/login/verify-code', ['code' => session('login_code_development')])
            ->assertRedirect('/election-rules');
        $this->assertAuthenticatedAs($colleague);
    }

    public function test_voters_behind_a_trusted_proxy_are_limited_by_their_own_address(): void
    {
        config([
            'trustedproxy.proxies' => '*',
            'election.sign_in_limits.per_network_per_minute' => 2,
        ]);

        foreach (['198.51.100.10', '198.51.100.11', '198.51.100.12'] as $index => $voterAddress) {
            $voter = $this->createVoter("proxied-{$index}@example.test");

            $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.5'])
                ->withHeader('X-Forwarded-For', $voterAddress)
                ->post('/account/start', ['email' => $voter->email])
                ->assertRedirect('/login');
            $this->flushSession();
        }
    }

    private function startSignIn(User $voter): void
    {
        $this->post('/account/start', ['email' => $voter->email])->assertRedirect('/login');
        $this->post('/login', ['email' => $voter->email, 'password' => self::PASSWORD])
            ->assertRedirect('/login/verify-code');
    }

    private function createVoter(string $email): User
    {
        return User::factory()->create([
            'email' => $email,
            'password' => self::PASSWORD,
            'role' => 'voter',
            'must_change_password' => false,
            'password_changed_at' => now(),
        ]);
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
