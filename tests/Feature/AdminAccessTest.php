<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Election;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_regular_admin_cannot_view_or_reset_election_settings(): void
    {
        $election = $this->createElection();
        $admin = $this->createAdmin('election-admin', 'election_admin');

        $this->actingAs($admin, 'admin')->withSession(['admin_mfa_verified' => true])
            ->get('/admin/election-settings')
            ->assertForbidden();

        $this->post('/admin/election-settings/reset')->assertForbidden();
        $this->assertNotNull($election->fresh()->opens_at);
    }

    public function test_super_admin_can_create_a_regular_admin_with_a_first_login_password(): void
    {
        $superAdmin = $this->createAdmin('super-admin', 'super_admin');
        $password = 'Admin8!x';
        $payload = [
            'first_name' => 'Amina',
            'last_name' => 'Staff',
            'username' => 'amina-staff',
            'email' => 'AMINA.STAFF@ARDUUTH.TEST',
            'password' => $password,
            'role' => 'super_admin',
            'status' => 'inactive',
        ];

        $this->actingAs($superAdmin, 'admin')->withSession(['admin_mfa_verified' => true])
            ->post('/admin/admin-access', $payload)
            ->assertRedirect();

        $createdAdmin = Admin::query()->where('username', 'amina-staff')->firstOrFail();
        $this->assertSame('Amina Staff', $createdAdmin->name);
        $this->assertSame('amina.staff@arduuth.test', $createdAdmin->email);
        $this->assertSame('election_admin', $createdAdmin->role);
        $this->assertSame('active', $createdAdmin->status);
        $this->assertTrue($createdAdmin->must_change_password);
        $this->assertTrue(Hash::check($password, $createdAdmin->password));
    }

    public function test_super_admin_cannot_create_an_admin_with_a_password_shorter_than_eight_characters(): void
    {
        $superAdmin = $this->createAdmin('super-admin', 'super_admin');

        $this->actingAs($superAdmin, 'admin')->withSession(['admin_mfa_verified' => true])
            ->from('/admin/admin-access')
            ->post('/admin/admin-access', [
                'first_name' => 'Amina',
                'last_name' => 'Staff',
                'username' => 'amina-staff',
                'email' => 'amina.staff@arduuth.test',
                'password' => 'Admin7!',
            ])
            ->assertRedirect('/admin/admin-access')
            ->assertSessionHasErrors('password');

        $this->assertDatabaseMissing('admins', ['username' => 'amina-staff']);
    }

    public function test_regular_admin_cannot_create_another_admin(): void
    {
        $admin = $this->createAdmin('election-admin', 'election_admin');

        $this->actingAs($admin, 'admin')->withSession(['admin_mfa_verified' => true])
            ->post('/admin/admin-access', [
                'first_name' => 'New',
                'last_name' => 'Admin',
                'username' => 'new-admin',
                'email' => 'new-admin@example.test',
                'password' => 'initial-admin-password-123',
            ])
            ->assertForbidden();

        $this->assertDatabaseMissing('admins', ['username' => 'new-admin']);
    }

    public function test_administrator_register_excludes_super_admin_accounts(): void
    {
        $superAdmin = $this->createAdmin('super-admin', 'super_admin');
        $regularAdmin = $this->createAdmin('election-admin', 'election_admin');

        $response = $this->actingAs($superAdmin, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->get('/admin/admin-access')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('admin/Section'));

        $this->assertSame(
            [$regularAdmin->getKey()],
            array_column($response->inertiaProps('rows'), 'id'),
        );
    }

    public function test_voter_and_regular_admin_activity_is_recorded_but_super_admin_activity_is_excluded(): void
    {
        $election = $this->createElection();
        $election->forceFill([
            'opens_at' => now()->subMinute(),
            'closes_at' => now()->addHours(4),
            'lifecycle' => 'open',
            'suspended' => false,
        ])->save();

        $voter = User::factory()->create([
            'member_id' => 'ARD-AUDIT-001',
            'role' => 'voter',
            'must_change_password' => false,
        ]);
        $regularAdmin = $this->createAdmin('election-admin', 'election_admin');
        $superAdmin = $this->createAdmin('super-admin', 'super_admin');

        $this->actingAs($regularAdmin, 'admin')->withSession(['admin_mfa_verified' => true])
            ->post('/admin/members/eligibility', [
                'user_ids' => [$voter->getKey()],
                'eligible' => true,
            ])
            ->assertRedirect();

        $this->actingAs($voter, 'web')
            ->post('/election-rules/accept')
            ->assertRedirect('/ballot');

        $this->actingAs($superAdmin, 'admin')->withSession(['admin_mfa_verified' => true])
            ->post('/admin/members/eligibility', [
                'user_ids' => [$voter->getKey()],
                'eligible' => false,
            ])
            ->assertRedirect();

        $this->assertDatabaseCount('audit_events', 2);
        $this->assertDatabaseHas('audit_events', [
            'admin_id' => $regularAdmin->getKey(),
            'action' => 'Voter eligibility updated',
        ]);
        $this->assertDatabaseHas('audit_events', [
            'actor_id' => $voter->getKey(),
            'action' => 'Election rules accepted',
        ]);
        $this->assertDatabaseMissing('audit_events', [
            'admin_id' => $superAdmin->getKey(),
        ]);

        $response = $this->actingAs($superAdmin, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->get('/admin/settings-audit')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('settingsAudit.auditLoggingConfigured', true)
                ->has('auditEvents', 2));

        $auditEvents = $response->inertiaProps('auditEvents');
        $this->assertContains($regularAdmin->name, array_column($auditEvents, 'actor'));
        $this->assertContains($voter->fullName(), array_column($auditEvents, 'actor'));
        $this->assertContains('Admin', array_column($auditEvents, 'actorType'));
        $this->assertContains('User', array_column($auditEvents, 'actorType'));
        $this->assertNotContains($superAdmin->name, array_column($auditEvents, 'actor'));
        $this->assertSame(false, $election->fresh()->suspended);
    }

    private function createAdmin(string $username, string $role): Admin
    {
        return Admin::query()->create([
            'name' => Str::headline($username),
            'username' => $username,
            'email' => $username.'@example.test',
            'password' => 'long-enough-admin-password',
            'role' => $role,
            'status' => 'active',
            'must_change_password' => false,
            'two_factor_confirmed_at' => now(),
        ]);
    }

    private function createElection(): Election
    {
        return Election::query()->create([
            'id' => (string) Str::uuid(),
            'title' => 'Test Election',
            'year' => 2026,
            'opens_at' => now()->addDays(2),
            'closes_at' => now()->addDays(2)->addHours(4),
            'timezone' => 'Africa/Lagos',
            'ballot_version' => 'test-v1',
            'lifecycle' => 'draft',
            'suspended' => false,
        ]);
    }
}
