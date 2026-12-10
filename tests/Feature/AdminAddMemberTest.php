<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\AuditEvent;
use App\Models\Election;
use App\Models\ElectorEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminAddMemberTest extends TestCase
{
    use RefreshDatabase;

    public function test_election_admin_can_add_an_eligible_member(): void
    {
        $admin = $this->authenticateMemberManager('election_admin');
        $election = $this->createElection(now()->addDay());

        $this->from('/admin/members')
            ->post('/admin/members', [
                'first_name' => 'Dr. Amina',
                'last_name' => 'Okoro',
                'email' => '  Amina.Okoro@Example.TEST ',
                'member_type' => 'member',
                'eligible' => true,
            ])
            ->assertRedirect('/admin/members')
            ->assertSessionHasNoErrors()
            ->assertSessionHas('member_message');

        $member = User::query()->where('email', 'amina.okoro@example.test')->firstOrFail();
        $this->assertSame('Amina', $member->first_name);
        $this->assertSame('Okoro', $member->last_name);
        $this->assertSame('voter', $member->role);
        $this->assertSame('member', $member->member_type);
        $this->assertSame('ARD-2026-001', $member->member_id);
        $this->assertTrue((bool) $member->must_change_password);

        $entry = ElectorEntry::query()->where('user_id', $member->id)->firstOrFail();
        $this->assertSame($election->id, $entry->election_id);
        $this->assertSame('ARD-2026-001', $entry->member_id);
        $this->assertTrue($entry->eligible);

        $audit = AuditEvent::query()->where('action', 'member.created')->firstOrFail();
        $this->assertEquals($admin->id, $audit->admin_id);
        $this->assertEquals($member->id, $audit->context['member_user_id']);
    }

    public function test_super_admin_can_add_an_ineligible_house_officer_with_the_next_member_id(): void
    {
        $this->authenticateMemberManager('super_admin');
        $this->createElection(now()->addDay());
        User::factory()->create(['member_id' => 'ARD-2026-041', 'role' => 'voter']);

        $this->post('/admin/members', [
            'first_name' => 'Chidi',
            'last_name' => 'Obi',
            'email' => 'chidi.obi@example.test',
            'member_type' => 'house_officer',
            'eligible' => false,
        ])->assertSessionHasNoErrors();

        $member = User::query()->where('email', 'chidi.obi@example.test')->firstOrFail();
        $this->assertSame('house_officer', $member->member_type);
        $this->assertSame('ARD-2026-042', $member->member_id);
        $this->assertFalse(ElectorEntry::query()->where('user_id', $member->id)->firstOrFail()->eligible);
    }

    public function test_adding_a_member_rejects_a_duplicate_email(): void
    {
        $this->authenticateMemberManager('election_admin');
        $this->createElection(now()->addDay());
        User::factory()->create(['email' => 'taken@example.test', 'member_id' => 'ARD-TAKEN-001', 'role' => 'voter']);

        $this->post('/admin/members', [
            'first_name' => 'Second',
            'last_name' => 'Person',
            'email' => 'TAKEN@example.test',
            'member_type' => 'member',
            'eligible' => true,
        ])->assertSessionHasErrors('email');

        $this->assertSame(1, User::query()->whereRaw('LOWER(email) = ?', ['taken@example.test'])->count());
        $this->assertSame(0, ElectorEntry::query()->count());
    }

    public function test_adding_a_member_validates_required_fields_and_category(): void
    {
        $this->authenticateMemberManager('election_admin');
        $this->createElection(now()->addDay());

        $this->post('/admin/members', [
            'first_name' => '',
            'last_name' => '',
            'email' => 'not-an-email',
            'member_type' => 'admin',
        ])->assertSessionHasErrors(['first_name', 'last_name', 'email', 'member_type', 'eligible']);

        $this->assertSame(0, User::query()->count());
    }

    public function test_members_cannot_be_added_after_the_poll_opens(): void
    {
        $this->authenticateMemberManager('election_admin');
        $this->createElection(now()->subHour());

        $this->post('/admin/members', [
            'first_name' => 'Late',
            'last_name' => 'Member',
            'email' => 'late@example.test',
            'member_type' => 'member',
            'eligible' => true,
        ])->assertSessionHasErrors('eligible');

        $this->assertFalse(User::query()->where('email', 'late@example.test')->exists());
    }

    public function test_unauthenticated_requests_cannot_add_members(): void
    {
        $this->createElection(now()->addDay());

        $this->post('/admin/members', [
            'first_name' => 'Anonymous',
            'last_name' => 'Person',
            'email' => 'anonymous@example.test',
            'member_type' => 'member',
            'eligible' => true,
        ])->assertRedirect();

        $this->assertFalse(User::query()->where('email', 'anonymous@example.test')->exists());
    }

    private function authenticateMemberManager(string $role): Admin
    {
        $admin = Admin::query()->create([
            'name' => 'Election Manager',
            'username' => 'election-manager',
            'email' => 'manager@example.test',
            'password' => 'long-enough-admin-password',
            'role' => $role,
            'status' => 'active',
            'must_change_password' => false,
            'two_factor_confirmed_at' => now(),
        ]);

        $this->actingAs($admin, 'admin')->withSession(['admin_mfa_verified' => true]);

        return $admin;
    }

    private function createElection(\DateTimeInterface $opensAt): Election
    {
        return Election::query()->create([
            'id' => (string) Str::uuid(),
            'title' => 'Test Election',
            'year' => 2026,
            'opens_at' => $opensAt,
            'closes_at' => now()->addDays(2),
            'timezone' => 'Africa/Lagos',
            'ballot_version' => 'test-v1',
            'lifecycle' => 'draft',
            'suspended' => false,
        ]);
    }
}
