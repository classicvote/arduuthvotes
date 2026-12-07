<?php

namespace Tests\Feature;

use App\Models\Election;
use App\Models\User;
use App\Notifications\LoginVerificationCodeNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\TestCase;

class ElectionWindowAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_voter_login_is_blocked_until_the_election_schedule_is_published(): void
    {
        $user = User::factory()->create([
            'email' => 'voter@example.test',
            'password' => 'A-valid-password-for-the-member',
            'role' => 'voter',
        ]);
        Notification::fake();

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'A-valid-password-for-the-member',
        ])->assertRedirect('/')
            ->assertSessionHasErrors([
                'email' => 'Voter access is unavailable because the election schedule has not been published.',
            ]);

        $this->assertGuest();
        Notification::assertNothingSent();
    }

    public function test_voter_password_and_poll_routes_are_blocked_before_the_opening_time(): void
    {
        $this->freezeTime();
        $opensAt = now()->addHour();
        $this->createElection($opensAt, now()->addHours(2), 'open');
        $user = User::factory()->create([
            'email' => 'voter@example.test',
            'password' => 'A-valid-password-for-the-member',
            'role' => 'voter',
            'must_change_password' => true,
        ]);
        $expectedError = 'Voter access opens on '.$opensAt
            ->timezone('Africa/Lagos')
            ->format('l, F j, Y \a\t g:i A T').'. You cannot sign in or change your password before then.';

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'A-valid-password-for-the-member',
        ])->assertRedirect('/')
            ->assertSessionHasErrors(['email' => $expectedError]);

        $this->actingAs($user)->post('/password/setup', [
            'current' => 'A-valid-password-for-the-member',
            'new' => 'A-new-secure-password-for-the-member',
            'new_confirmation' => 'A-new-secure-password-for-the-member',
        ])->assertRedirect('/')
            ->assertSessionHasErrors(['email' => $expectedError]);

        $this->assertTrue(Hash::check('A-valid-password-for-the-member', $user->fresh()->password));

        $this->get('/ballot')->assertRedirect('/')
            ->assertSessionHasErrors(['email' => $expectedError]);
        $this->get('/recover')->assertRedirect('/')
            ->assertSessionHasErrors(['email' => $expectedError]);
    }

    public function test_voter_can_start_login_at_the_exact_scheduled_opening_time(): void
    {
        $this->freezeTime();
        $opensAt = now();
        $this->createElection($opensAt, now()->addHour(), 'open');
        $user = User::factory()->create([
            'email' => 'voter@example.test',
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

        Notification::assertSentTo($user, LoginVerificationCodeNotification::class);
    }

    public function test_voter_password_setup_accepts_eight_characters_and_rejects_seven(): void
    {
        $this->freezeTime();
        $this->createElection(now()->subMinute(), now()->addHour(), 'open');
        Mail::fake();
        $user = User::factory()->create([
            'email_verified_at' => now(),
            'password' => 'A-valid-password-for-the-member',
            'role' => 'voter',
            'must_change_password' => true,
        ]);

        $this->actingAs($user)
            ->from('/setup-password')
            ->post('/password/setup', [
                'current' => 'A-valid-password-for-the-member',
                'new' => 'A7-psw!',
                'new_confirmation' => 'A7-psw!',
            ])
            ->assertRedirect('/setup-password')
            ->assertSessionHasErrors('new');
        $this->assertTrue(Hash::check('A-valid-password-for-the-member', $user->fresh()->password));

        $this->actingAs($user)
            ->post('/password/setup', [
                'current' => 'A-valid-password-for-the-member',
                'new' => 'A7-pswd!',
                'new_confirmation' => 'A7-pswd!',
            ])
            ->assertRedirect('/password-updated');

        $this->assertTrue(Hash::check('A7-pswd!', $user->fresh()->password));
        $this->assertFalse((bool) $user->fresh()->must_change_password);
    }

    public function test_password_changes_are_blocked_after_the_election_closes(): void
    {
        $this->freezeTime();
        $this->createElection(now()->subHours(2), now()->subMinute(), 'closed');
        $user = User::factory()->create([
            'password' => 'A-valid-password-for-the-member',
            'role' => 'voter',
            'must_change_password' => true,
        ]);

        $this->post('/account/start', ['email' => $user->email])
            ->assertRedirect('/results')
            ->assertSessionHasErrors([
                'email' => 'Password changes are unavailable after the election closes.',
            ]);

        $this->actingAs($user)->post('/password/setup', [
            'current' => 'A-valid-password-for-the-member',
            'new' => 'A-new-secure-password-for-the-member',
            'new_confirmation' => 'A-new-secure-password-for-the-member',
        ])->assertRedirect('/results')
            ->assertSessionHasErrors([
                'email' => 'Password changes are unavailable after the election closes.',
            ]);

        $this->assertTrue(Hash::check('A-valid-password-for-the-member', $user->fresh()->password));
    }

    private function createElection(\DateTimeInterface $opensAt, \DateTimeInterface $closesAt, string $lifecycle): Election
    {
        return Election::query()->create([
            'id' => (string) Str::uuid(),
            'title' => 'Test Election',
            'year' => 2026,
            'opens_at' => $opensAt,
            'closes_at' => $closesAt,
            'timezone' => 'Africa/Lagos',
            'ballot_version' => 'test-v1',
            'lifecycle' => $lifecycle,
            'suspended' => false,
        ]);
    }
}
