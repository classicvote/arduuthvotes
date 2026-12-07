<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Election;
use App\Models\ElectorEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Tests\TestCase;

class AdminOverviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_overview_counts_only_eligible_voters_and_their_submitted_ballots(): void
    {
        $election = $this->createElection();
        $votedEligibleVoter = $this->createVoter($election, true);
        $notVotedEligibleVoter = $this->createVoter($election, true);
        $votedIneligibleVoter = $this->createVoter($election, false);
        $this->submitParticipation($election, $votedEligibleVoter);
        $this->submitParticipation($election, $votedIneligibleVoter);

        $response = $this->authenticateAdmin()->get('/admin/overview')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('admin/Overview'));

        $this->assertSame(3, $response->inertiaProps('memberCount'));
        $this->assertSame([
            'eligible' => 2,
            'voted' => 1,
            'turnout' => 50,
        ], $response->inertiaProps('participation'));
    }

    public function test_overview_partial_reload_returns_only_live_participation_props(): void
    {
        $election = $this->createElection();
        $voter = $this->createVoter($election, true);
        $this->authenticateAdmin()->get('/admin/overview')->assertOk();
        $version = Inertia::getVersion();

        $this->withHeaders([
            'X-Inertia' => 'true',
            'X-Inertia-Version' => $version,
            'X-Inertia-Partial-Component' => 'admin/Overview',
            'X-Inertia-Partial-Data' => 'participation,serverNow',
        ])->get('/admin/overview')
            ->assertOk()
            ->assertJsonPath('props.participation.voted', 0)
            ->assertJsonMissingPath('props.memberCount');

        $this->submitParticipation($election, $voter);

        $this->withHeaders([
            'X-Inertia' => 'true',
            'X-Inertia-Version' => $version,
            'X-Inertia-Partial-Component' => 'admin/Overview',
            'X-Inertia-Partial-Data' => 'participation,serverNow',
        ])->get('/admin/overview')
            ->assertOk()
            ->assertJsonPath('props.participation.voted', 1)
            ->assertJsonMissingPath('props.memberCount');
    }

    public function test_settings_audit_page_uses_real_defaults_without_member_rows_or_fake_audit_entries(): void
    {
        $this->createVoter(null, true);

        $response = $this->authenticateAdmin()->get('/admin/settings-audit')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('admin/Section')
                ->where('section', 'settings-audit')
                ->where('settingsAudit.associationName', 'ARD-UUTH')
                ->where('settingsAudit.supportEmail', 'info@arduuthvotes.org')
                ->where('settingsAudit.defaultRowsPerPage', 10)
                ->where('settingsAudit.refreshIntervalSeconds', 30)
                ->where('settingsAudit.mfaRequired', true)
                ->where('settingsAudit.auditLoggingConfigured', true)
                ->has('auditEvents', 0));

        $this->assertSame([], $response->inertiaProps('rows'));
    }

    private function authenticateAdmin(): self
    {
        $admin = Admin::query()->create([
            'name' => 'Election Manager',
            'username' => 'election-manager',
            'email' => 'manager@example.test',
            'password' => 'long-enough-admin-password',
            'role' => 'election_admin',
            'status' => 'active',
            'must_change_password' => false,
            'two_factor_confirmed_at' => now(),
        ]);

        return $this->actingAs($admin, 'admin')->withSession(['admin_mfa_verified' => true]);
    }

    private function createElection(): Election
    {
        return Election::query()->create([
            'id' => (string) Str::uuid(),
            'title' => 'Test Election',
            'year' => 2026,
            'opens_at' => now()->subHour(),
            'closes_at' => now()->addHour(),
            'timezone' => 'Africa/Lagos',
            'ballot_version' => 'test-v1',
            'lifecycle' => 'open',
            'suspended' => false,
        ]);
    }

    private function createVoter(?Election $election, bool $eligible): User
    {
        $voter = User::factory()->create([
            'role' => 'voter',
            'member_id' => 'ARD-OVERVIEW-'.Str::uuid(),
        ]);

        if ($election) {
            ElectorEntry::query()->create([
                'id' => (string) Str::uuid(),
                'election_id' => $election->getKey(),
                'user_id' => $voter->getKey(),
                'member_id' => (string) $voter->member_id,
                'eligible' => $eligible,
            ]);
        }

        return $voter;
    }

    private function submitParticipation(Election $election, User $voter): void
    {
        $election->participations()->create([
            'id' => (string) Str::uuid(),
            'user_id' => $voter->getKey(),
            'acknowledgement' => (string) Str::uuid(),
            'status' => 'submitted',
            'submitted_at' => now(),
        ]);
    }
}
