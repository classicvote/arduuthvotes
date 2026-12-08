<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\AuditEvent;
use App\Models\Election;
use App\Models\ElectorEntry;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_admin_can_edit_an_administrator(): void
    {
        $administrator = $this->createAdmin('election_admin');

        $this->actingAsAdmin($this->createAdmin('super_admin'))
            ->patch("/admin/admin-access/{$administrator->id}", [
                'name' => 'Updated Name',
                'username' => 'Updated-User',
                'email' => 'UPDATED@example.test',
                'role' => 'support_admin',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $administrator->refresh();
        $this->assertSame('Updated Name', $administrator->name);
        $this->assertSame('updated-user', $administrator->username);
        $this->assertSame('updated@example.test', $administrator->email);
        $this->assertSame('support_admin', $administrator->role);
    }

    public function test_administrators_cannot_be_promoted_to_super_admin(): void
    {
        $administrator = $this->createAdmin('election_admin');

        $this->actingAsAdmin($this->createAdmin('super_admin'))
            ->patch("/admin/admin-access/{$administrator->id}", [
                'name' => $administrator->name,
                'username' => $administrator->username,
                'email' => $administrator->email,
                'role' => 'super_admin',
            ])
            ->assertSessionHasErrors('role');

        $this->assertSame('election_admin', $administrator->fresh()->role);
    }

    public function test_deactivated_administrator_is_signed_out_on_their_next_request(): void
    {
        $administrator = $this->createAdmin('election_admin');

        $this->actingAsAdmin($this->createAdmin('super_admin'))
            ->patch("/admin/admin-access/{$administrator->id}/status", ['status' => 'inactive'])
            ->assertSessionHasNoErrors();

        $this->assertSame('inactive', $administrator->fresh()->status);

        $this->actingAsAdmin($administrator->fresh())
            ->get('/admin/members')
            ->assertRedirect('/admin/login');
    }

    public function test_super_admin_can_reactivate_an_administrator(): void
    {
        $administrator = $this->createAdmin('election_admin', ['status' => 'inactive']);

        $this->actingAsAdmin($this->createAdmin('super_admin'))
            ->patch("/admin/admin-access/{$administrator->id}/status", ['status' => 'active'])
            ->assertSessionHasNoErrors();

        $this->assertSame('active', $administrator->fresh()->status);
    }

    public function test_deleting_an_administrator_keeps_their_audit_history_attributed(): void
    {
        $administrator = $this->createAdmin('election_admin', ['name' => 'Dr. Removed Admin']);
        AuditEvent::query()->create([
            'id' => (string) Str::uuid(),
            'admin_id' => $administrator->id,
            'action' => 'Candidate added',
            'context' => ['record' => 'Candidates', 'outcome' => 'Success', 'details' => 'POST admin.candidates.store'],
            'created_at' => now(),
        ]);
        $superAdmin = $this->createAdmin('super_admin');

        $this->actingAsAdmin($superAdmin)
            ->delete("/admin/admin-access/{$administrator->id}")
            ->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('admins', ['id' => $administrator->id]);

        $this->actingAsAdmin($superAdmin)
            ->get('/admin/settings-audit')
            ->assertInertia(fn ($page) => $page
                ->where('auditEvents.0.actor', 'Dr. Removed Admin')
                ->where('auditEvents.0.actorType', 'Admin')
                ->where('auditEvents.0.action', 'Candidate added'));
    }

    public function test_regular_admin_cannot_manage_administrators(): void
    {
        $actingAdmin = $this->createAdmin('election_admin');
        $administrator = $this->createAdmin('support_admin');

        $this->actingAsAdmin($actingAdmin)->patch("/admin/admin-access/{$administrator->id}/status", ['status' => 'inactive'])->assertForbidden();
        $this->actingAsAdmin($actingAdmin)->delete("/admin/admin-access/{$administrator->id}")->assertForbidden();
        $this->actingAsAdmin($actingAdmin)->patch("/admin/admin-access/{$administrator->id}", [
            'name' => 'Hijacked',
            'username' => 'hijacked',
            'email' => 'hijacked@example.test',
            'role' => 'election_admin',
        ])->assertForbidden();

        $this->assertSame('active', $administrator->fresh()->status);
    }

    public function test_super_admin_accounts_cannot_be_managed(): void
    {
        $superAdmin = $this->createAdmin('super_admin');
        $otherSuperAdmin = $this->createAdmin('super_admin');

        $this->actingAsAdmin($superAdmin)->delete("/admin/admin-access/{$otherSuperAdmin->id}")->assertForbidden();
        $this->actingAsAdmin($superAdmin)->patch("/admin/admin-access/{$superAdmin->id}/status", ['status' => 'inactive'])->assertForbidden();

        $this->assertDatabaseHas('admins', ['id' => $otherSuperAdmin->id, 'status' => 'active']);
    }

    public function test_super_admin_can_change_the_refresh_interval_while_the_poll_is_open(): void
    {
        $election = $this->createElection(CarbonImmutable::now()->subHour());

        $this->actingAsAdmin($this->createAdmin('super_admin'))
            ->patch('/admin/settings-audit/refresh-interval', ['refresh_interval_seconds' => 15])
            ->assertSessionHasNoErrors();

        $this->assertSame(15, $election->fresh()->refreshIntervalSeconds());
        $this->assertSame('open', $election->fresh()->pollStatus());
    }

    public function test_refresh_interval_must_be_an_offered_option_and_is_super_admin_only(): void
    {
        $election = $this->createElection(CarbonImmutable::now()->addDay());

        $this->actingAsAdmin($this->createAdmin('super_admin'))
            ->patch('/admin/settings-audit/refresh-interval', ['refresh_interval_seconds' => 7])
            ->assertSessionHasErrors('refresh_interval_seconds');
        $this->actingAsAdmin($this->createAdmin('election_admin'))
            ->patch('/admin/settings-audit/refresh-interval', ['refresh_interval_seconds' => 30])
            ->assertForbidden();

        $this->assertSame(1, $election->fresh()->refreshIntervalSeconds());
    }

    public function test_admin_can_delete_a_member_who_has_not_voted_before_the_poll_opens(): void
    {
        $election = $this->createElection(CarbonImmutable::now()->addDay());
        $member = $this->createMember($election);

        $this->actingAsAdmin($this->createAdmin('election_admin'))
            ->delete("/admin/members/{$member->id}")
            ->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('users', ['id' => $member->id]);
        $this->assertDatabaseMissing('elector_entries', ['user_id' => $member->id]);
        $this->assertDatabaseHas('audit_events', ['action' => 'Member deleted']);
    }

    public function test_members_who_voted_or_any_member_after_the_poll_opens_cannot_be_deleted(): void
    {
        $election = $this->createElection(CarbonImmutable::now()->subHour());
        $member = $this->createMember($election);

        $this->actingAsAdmin($this->createAdmin('super_admin'))
            ->delete("/admin/members/{$member->id}")
            ->assertSessionHasErrors('member');
        $this->assertDatabaseHas('users', ['id' => $member->id]);

        $election->forceFill(['opens_at' => CarbonImmutable::now()->addDay(), 'closes_at' => CarbonImmutable::now()->addDays(2)])->save();
        $election->participations()->create([
            'id' => (string) Str::uuid(),
            'user_id' => $member->id,
            'acknowledgement' => (string) Str::uuid(),
            'status' => 'submitted',
            'submitted_at' => now(),
        ]);

        $this->actingAsAdmin($this->createAdmin('super_admin'))
            ->delete("/admin/members/{$member->id}")
            ->assertSessionHasErrors('member');
        $this->assertDatabaseHas('users', ['id' => $member->id]);
    }

    public function test_support_officers_cannot_delete_members(): void
    {
        $member = $this->createMember($this->createElection(CarbonImmutable::now()->addDay()));

        $this->actingAsAdmin($this->createAdmin('support_admin'))
            ->delete("/admin/members/{$member->id}")
            ->assertForbidden();
    }

    private function actingAsAdmin(Admin $admin): self
    {
        return $this->actingAs($admin, 'admin')->withSession(['admin_mfa_verified' => true]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function createAdmin(string $role, array $overrides = []): Admin
    {
        return Admin::query()->create(array_replace([
            'name' => Str::headline($role),
            'username' => Str::slug($role).'-'.Str::lower(Str::random(6)),
            'email' => Str::lower(Str::random(10)).'@example.test',
            'password' => 'long-enough-admin-password',
            'role' => $role,
            'status' => 'active',
            'must_change_password' => false,
            'two_factor_confirmed_at' => now(),
        ], $overrides));
    }

    private function createElection(CarbonImmutable $opensAt): Election
    {
        return Election::query()->create([
            'id' => (string) Str::uuid(),
            'title' => 'ARD-UUTH Election 2026',
            'year' => 2026,
            'opens_at' => $opensAt,
            'closes_at' => $opensAt->addHours(4),
            'timezone' => 'Africa/Lagos',
            'ballot_version' => 'test-v1',
            'lifecycle' => 'open',
            'suspended' => false,
        ]);
    }

    private function createMember(Election $election): User
    {
        $member = User::factory()->create([
            'member_id' => 'ARD-'.Str::upper(Str::random(8)),
            'role' => 'voter',
        ]);

        ElectorEntry::query()->create([
            'id' => (string) Str::uuid(),
            'election_id' => $election->id,
            'user_id' => $member->id,
            'member_id' => $member->member_id,
            'eligible' => true,
        ]);

        return $member;
    }
}
