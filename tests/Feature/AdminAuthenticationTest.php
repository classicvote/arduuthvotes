<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Notifications\AdminVerificationCodeNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AdminAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_administrator_login_redirects_to_password_change_when_required(): void
    {
        $admin = Admin::create([
            'name' => 'Design Admin One',
            'username' => 'admin1',
            'email' => 'admin1@arduuth.test',
            'password' => 'initial-password-that-is-long',
            'role' => 'super_admin',
            'status' => 'active',
            'must_change_password' => true,
        ]);

        $response = $this->post('/admin/login', [
            'username' => 'admin1',
            'password' => 'initial-password-that-is-long',
        ]);

        $response->assertRedirect('/admin/password/change');
        $this->assertAuthenticatedAs($admin, 'admin');
    }

    public function test_inactive_administrator_is_rejected(): void
    {
        $admin = Admin::create([
            'name' => 'Inactive Admin',
            'username' => 'inactive',
            'email' => 'inactive@arduuth.test',
            'password' => 'initial-password-that-is-long',
            'role' => 'election_admin',
            'status' => 'inactive',
            'must_change_password' => false,
            'two_factor_confirmed_at' => now(),
        ]);

        $response = $this->post('/admin/login', [
            'username' => 'inactive',
            'password' => 'initial-password-that-is-long',
        ]);

        $response->assertSessionHasErrors('username');
        $this->assertGuest('admin');
    }

    public function test_invalid_administrator_credentials_are_shown_on_the_login_page(): void
    {
        $this->from('/admin/login')
            ->followingRedirects()
            ->post('/admin/login', [
                'username' => 'admin1',
                'password' => 'incorrect-password',
            ])
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('admin/auth/Login')
                ->where('errors.username', 'The administrator credentials are invalid.'));
    }

    public function test_voter_guard_cannot_access_administrator_pages(): void
    {
        $this->get('/admin/overview')->assertRedirect('/admin/login');
    }

    public function test_admin_root_redirects_to_login(): void
    {
        $this->get('/admin')->assertRedirect('/admin/login');
    }

    public function test_password_change_is_required_before_mfa(): void
    {
        $admin = Admin::create([
            'name' => 'Design Admin Two',
            'username' => 'admin2',
            'email' => 'admin2@arduuth.test',
            'password' => Hash::make('initial-password-that-is-long'),
            'role' => 'election_admin',
            'status' => 'active',
            'must_change_password' => true,
        ]);

        $this->actingAs($admin, 'admin')
            ->get('/admin/overview')
            ->assertRedirect('/admin/password/change');
    }

    public function test_administrator_password_change_accepts_eight_characters_and_rejects_seven(): void
    {
        $admin = Admin::create([
            'name' => 'Password Change Admin',
            'username' => 'password-change',
            'email' => 'password-change@arduuth.test',
            'password' => 'initial-password-that-is-long',
            'role' => 'election_admin',
            'status' => 'active',
            'must_change_password' => true,
        ]);

        $this->actingAs($admin, 'admin')
            ->from('/admin/password/change')
            ->post('/admin/password/change', [
                'current_password' => 'initial-password-that-is-long',
                'password' => 'Admin7!',
                'password_confirmation' => 'Admin7!',
            ])
            ->assertRedirect('/admin/password/change')
            ->assertSessionHasErrors('password');
        $this->assertTrue(Hash::check('initial-password-that-is-long', $admin->fresh()->password));

        $this->actingAs($admin, 'admin')
            ->post('/admin/password/change', [
                'current_password' => 'initial-password-that-is-long',
                'password' => 'Admin8!x',
                'password_confirmation' => 'Admin8!x',
            ])
            ->assertRedirect('/admin/mfa/enroll');

        $this->assertTrue(Hash::check('Admin8!x', $admin->fresh()->password));
        $this->assertFalse((bool) $admin->fresh()->must_change_password);
    }

    public function test_remembered_administrator_still_completes_mfa_challenge(): void
    {
        Notification::fake();
        $admin = Admin::create([
            'name' => 'Remembered Admin',
            'username' => 'remembered',
            'email' => 'remembered@arduuth.test',
            'password' => 'initial-password-that-is-long',
            'role' => 'super_admin',
            'status' => 'active',
            'must_change_password' => false,
            'two_factor_confirmed_at' => now(),
        ]);

        $response = $this->post('/admin/login', [
            'username' => 'REMEMBERED',
            'password' => 'initial-password-that-is-long',
            'remember' => true,
        ]);

        $response->assertRedirect('/admin/mfa/challenge');
        $response->assertCookie($this->app['auth']->guard('admin')->getRecallerName());

        $this->withSession(['admin_mfa_verified' => false])
            ->get('/admin/mfa/challenge')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('admin/auth/MfaChallenge'));

        $this->assertNotEmpty(session('admin_mfa_code'));
        Notification::assertSentTo($admin, AdminVerificationCodeNotification::class, function ($notification, $channels) {
            return in_array('mail', $channels, true) && Hash::check($notification->code, session('admin_mfa_code'));
        });
        $this->get('/admin/mfa/challenge')->assertOk();
        Notification::assertSentToTimes($admin, AdminVerificationCodeNotification::class, 1);
    }
}
