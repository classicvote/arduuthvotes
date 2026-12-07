<?php

namespace Tests\Feature;

use App\Models\Election;
use App\Models\TestUserTemporaryLink;
use App\Models\User;
use App\Notifications\PasswordResetLinkNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Tests\TestCase;

class PasswordResetControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_registered_member_can_reset_password_once_with_a_five_minute_link(): void
    {
        $this->createOpenElection();
        Notification::fake();
        $user = User::factory()->create([
            'first_name' => 'Amina',
            'last_name' => 'Okoro',
            'email' => 'amina@example.test',
            'password' => Hash::make('Original-Password-2026!'),
            'email_verified_at' => null,
            'password_changed_at' => null,
            'must_change_password' => true,
        ]);
        $token = null;

        $this->get('/recover')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('auth/ForgotPassword'));

        $this->post('/recover', ['email' => $user->email])
            ->assertRedirect(route('password.request'));

        Notification::assertSentTo(
            $user,
            PasswordResetLinkNotification::class,
            function (PasswordResetLinkNotification $notification, array $channels) use (&$token): bool {
                $token = $notification->token;

                return in_array('mail', $channels, true);
            },
        );
        $this->assertIsString($token);
        $this->assertNotSame('', $token);
        $this->assertSame(5, config('auth.passwords.users.expire'));
        $this->assertTrue(Password::broker()->tokenExists($user, $token));

        $this->from(route('password.reset', ['token' => $token, 'email' => $user->email]))
            ->post('/reset-password', [
                'email' => $user->email,
                'token' => $token,
                'password' => 'A7-psw!',
                'password_confirmation' => 'A7-psw!',
            ])
            ->assertRedirect(route('password.reset', ['token' => $token, 'email' => $user->email]))
            ->assertSessionHasErrors('password');
        $this->assertTrue(Password::broker()->tokenExists($user, $token));

        $this->assertDatabaseHas('password_reset_events', [
            'user_id' => $user->id,
            'email_hash' => hash('sha256', $user->email),
            'event' => 'link_sent',
        ]);

        $resetPage = $this->get(route('password.reset', ['token' => $token, 'email' => $user->email]))
            ->assertOk();
        $resetPage->assertInertia(fn ($page) => $page
            ->component('auth/PasswordReset')
            ->where('validToken', true)
            ->where('email', $user->email));

        $newPassword = 'A7-pswd!';
        $this->post('/reset-password', [
            'email' => $user->email,
            'token' => $token,
            'password' => $newPassword,
            'password_confirmation' => $newPassword,
        ])->assertRedirect('/password-updated');

        $this->assertTrue(Hash::check($newPassword, $user->fresh()->password));
        $this->assertFalse((bool) $user->fresh()->must_change_password);
        $this->assertNotNull($user->fresh()->password_changed_at);
        $this->assertNotNull($user->fresh()->email_verified_at);
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $user->email]);
        $this->get('/password-updated')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('auth/PasswordUpdated'));
        $this->get('/login')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('auth/Login')
                ->where('email', $user->email));
        $this->assertDatabaseHas('password_reset_events', [
            'user_id' => $user->id,
            'event' => 'reset_completed',
        ]);

        $this->from(route('password.reset', ['token' => $token, 'email' => $user->email]))
            ->post('/reset-password', [
                'email' => $user->email,
                'token' => $token,
                'password' => 'Another-Portal-Password-2026!',
                'password_confirmation' => 'Another-Portal-Password-2026!',
            ])
            ->assertSessionHasErrors('email');

        $this->assertTrue(Hash::check($newPassword, $user->fresh()->password));
    }

    public function test_expired_reset_link_cannot_be_used(): void
    {
        $this->createOpenElection();
        $this->freezeTime();
        Notification::fake();
        $user = User::factory()->create([
            'email' => 'expiry@example.test',
            'password' => Hash::make('Original-Password-2026!'),
        ]);
        $token = null;

        $this->post('/recover', ['email' => $user->email])
            ->assertRedirect(route('password.request'));

        Notification::assertSentTo(
            $user,
            PasswordResetLinkNotification::class,
            function (PasswordResetLinkNotification $notification) use (&$token): bool {
                $token = $notification->token;

                return true;
            },
        );

        $this->travel(6)->minutes();

        $resetPage = $this->get(route('password.reset', ['token' => $token, 'email' => $user->email]))
            ->assertOk();
        $resetPage->assertInertia(fn ($page) => $page
            ->component('auth/PasswordReset')
            ->where('validToken', false));

        $this->post('/reset-password', [
            'email' => $user->email,
            'token' => $token,
            'password' => 'ARD-Portal-Reset-Password-2026!',
            'password_confirmation' => 'ARD-Portal-Reset-Password-2026!',
        ])->assertSessionHasErrors('email');

        $this->assertTrue(Hash::check('Original-Password-2026!', $user->fresh()->password));
        $this->assertDatabaseHas('password_reset_events', [
            'user_id' => $user->id,
            'event' => 'invalid_link_opened',
        ]);
    }

    public function test_unknown_email_gets_the_same_request_confirmation_without_sending_a_notification(): void
    {
        $this->createOpenElection();
        Notification::fake();

        $this->post('/recover', ['email' => 'not-registered@example.test'])
            ->assertRedirect(route('password.request'));

        $page = $this->get('/recover')->assertOk();
        $page->assertInertia(fn ($inertiaPage) => $inertiaPage
            ->component('auth/ForgotPassword')
            ->where('linkRequested', true));

        Notification::assertNothingSent();
        $this->assertDatabaseHas('password_reset_events', [
            'user_id' => null,
            'email_hash' => hash('sha256', 'not-registered@example.test'),
            'event' => 'unknown_account',
        ]);
    }

    public function test_unknown_email_account_setup_request_does_not_disclose_account_membership(): void
    {
        $this->createOpenElection();
        Notification::fake();

        $this->post('/account/start', ['email' => 'not-registered@example.test'])
            ->assertRedirect('/')
            ->assertSessionHas(
                'setup_notice',
                'If this email belongs to an approved voter, a password setup link will be sent.',
            );

        Notification::assertNothingSent();
        $this->assertDatabaseHas('password_reset_events', [
            'user_id' => null,
            'email_hash' => hash('sha256', 'not-registered@example.test'),
            'event' => 'unknown_account',
        ]);
    }

    public function test_local_test_voter_reset_links_are_saved_until_used_instead_of_emailed(): void
    {
        $this->freezeTime();
        $this->createOpenElection();
        $this->withoutMiddleware(ThrottleRequests::class);
        config(['app.env' => 'local']);
        Notification::fake();
        $users = collect(range(1, 7))->map(fn (int $number) => User::factory()->unverified()->create([
            'first_name' => "Voter {$number}",
            'email' => "voter{$number}@example.test",
            'role' => 'voter',
            'email_verified_at' => null,
            'password_changed_at' => null,
            'must_change_password' => true,
        ]));

        foreach ($users as $user) {
            $this->post('/account/start', ['email' => $user->email])
                ->assertRedirect('/')
                ->assertSessionHas('welcome_notice', "Welcome, Dr. {$user->first_name}. Your local test password setup link was saved in test_user_temp_table. It expires in 5 minutes.");
        }

        Notification::assertNothingSent();
        $this->assertDatabaseCount('test_user_temp_table', 7);

        foreach ($users as $index => $user) {
            $temporaryLink = TestUserTemporaryLink::query()->where('email', $user->email)->firstOrFail();
            $urlParts = parse_url($temporaryLink->temporary_link);
            $query = [];
            parse_str($urlParts['query'] ?? '', $query);
            $token = basename($urlParts['path']);

            $this->assertSame(now()->addMinutes(5)->timestamp, $temporaryLink->expires_at->timestamp);
            $this->assertNull($temporaryLink->used_at);
            $this->assertTrue(Password::broker()->tokenExists($user, $token));

            $newPassword = 'Test-Voter-Password-2026-'.($index + 1);
            $this->post('/reset-password', [
                'email' => $user->email,
                'token' => $token,
                'password' => $newPassword,
                'password_confirmation' => $newPassword,
            ])->assertRedirect('/password-updated');

            $temporaryLink->refresh();
            $this->assertNull($temporaryLink->temporary_link);
            $this->assertNotNull($temporaryLink->used_at);
        }
    }

    public function test_other_local_voters_continue_to_receive_reset_link_notifications(): void
    {
        $this->createOpenElection();
        config(['app.env' => 'local']);
        Notification::fake();
        $user = User::factory()->unverified()->create([
            'email' => 'member@example.test',
            'role' => 'voter',
        ]);

        $this->post('/account/start', ['email' => $user->email])
            ->assertRedirect('/')
            ->assertSessionHas('welcome_notice');

        Notification::assertSentTo($user, PasswordResetLinkNotification::class);
        $this->assertDatabaseCount('test_user_temp_table', 0);
    }

    public function test_password_reset_page_escapes_member_names_in_its_email_template(): void
    {
        $user = User::factory()->make([
            'first_name' => '<script>alert(1)</script>',
            'last_name' => 'Member',
        ]);

        $html = view('mail.password-reset', [
            'user' => $user,
            'resetUrl' => 'https://election.example.test/reset-password/demo-token',
            'expiresInMinutes' => 5,
        ])->render();

        $this->assertStringContainsString('&lt;script&gt;', $html);
        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringContainsString('This secure link expires in <strong>5 minutes</strong>', $html);
    }

    public function test_login_verification_email_uses_escaped_voter_name_and_expiring_code(): void
    {
        $user = User::factory()->make([
            'first_name' => '<script>alert(1)</script>',
            'last_name' => 'Member',
        ]);

        $html = view('mail.login-verification', [
            'user' => $user,
            'code' => '123456',
            'expiresInMinutes' => 5,
        ])->render();

        $this->assertStringContainsString('&lt;script&gt;', $html);
        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringContainsString('123456', $html);
        $this->assertStringContainsString('This code expires in <strong>5 minutes</strong>', $html);
    }

    public function test_user_records_store_first_and_last_names_separately(): void
    {
        $user = User::factory()->create([
            'first_name' => 'Ada',
            'last_name' => 'Okoro',
        ]);

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'first_name' => 'Ada',
            'last_name' => 'Okoro',
        ]);
        $this->assertSame('Ada Okoro', $user->fullName());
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
