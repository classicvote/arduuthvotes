<?php

namespace Tests\Feature;

use App\Models\Election;
use App\Models\ElectorEntry;
use App\Models\Participation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class TestDataCleanupMigrationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_placeholder_voters_are_removed_and_real_members_are_kept(): void
    {
        $election = $this->createElection();
        $placeholder = $this->createVoter($election, 'ARD-UUTH-007', 'voter7@arduuth.org', 'Member', '7');
        $realWithSimilarId = $this->createVoter($election, 'ARD-UUTH-008', 'real.person@example.test', 'Amina', 'Okoro');
        $realWithSimilarName = $this->createVoter($election, 'ARD-2026-001', 'voter9@arduuth.org', 'Member', '9');

        $this->runMigration('2026_12_11_020100_delete_generated_placeholder_voters.php');

        $this->assertFalse(User::query()->whereKey($placeholder->id)->exists());
        $this->assertFalse(ElectorEntry::query()->where('user_id', $placeholder->id)->exists());
        $this->assertTrue(User::query()->whereKey($realWithSimilarId->id)->exists());
        $this->assertTrue(User::query()->whereKey($realWithSimilarName->id)->exists());
        $this->assertSame(2, ElectorEntry::query()->count());
    }

    public function test_test_ballots_are_cleared_without_touching_voters(): void
    {
        $election = $this->createElection();
        $voter = $this->createVoter($election, 'ARD-2026-001', 'amina@example.test', 'Amina', 'Okoro');
        Participation::query()->create([
            'id' => (string) Str::uuid(),
            'election_id' => $election->id,
            'user_id' => $voter->id,
            'acknowledgement' => 'ACK-TEST-0001',
            'status' => 'submitted',
            'submitted_at' => now(),
        ]);
        DB::table('ballot_envelopes')->insert([
            'id' => (string) Str::uuid(),
            'election_id' => $election->id,
            'ballot_version' => 'test-v1',
            'ciphertext' => 'encrypted',
            'key_version' => 1,
            'created_at' => now(),
        ]);

        $this->runMigration('2026_12_11_020000_clear_2026_test_ballots.php');

        $this->assertSame(0, DB::table('participations')->count());
        $this->assertSame(0, DB::table('ballot_envelopes')->count());
        $this->assertTrue(User::query()->whereKey($voter->id)->exists());
        $this->assertSame(1, ElectorEntry::query()->count());
    }

    public function test_members_without_valid_email_are_deleted_by_exact_name(): void
    {
        $election = $this->createElection();
        $targets = [
            $this->createVoter($election, 'ARD-2026-101', 'a@example.test', 'Emmanuel Nse', 'Joseph'),
            $this->createVoter($election, 'ARD-2026-102', 'b@example.test', 'Eseleigboria', 'Georgina Okouzi'),
            $this->createVoter($election, 'ARD-2026-103', 'c@example.test', 'Mfon Victor', 'Edet'),
            $this->createVoter($election, 'ARD-2026-104', 'd@example.test', 'Okon', 'Unyime Mkpong'),
            $this->createVoter($election, 'ARD-2026-105', 'e@example.test', 'Onuorha Luemer', 'Nnah'),
        ];
        $kept = $this->createVoter($election, 'ARD-2026-106', 'f@example.test', 'Emmanuel', 'Joseph');

        $this->runMigration('2026_12_11_030000_delete_members_without_valid_email.php');

        foreach ($targets as $target) {
            $this->assertFalse(User::query()->whereKey($target->id)->exists());
        }
        $this->assertTrue(User::query()->whereKey($kept->id)->exists());
        $this->assertSame(1, ElectorEntry::query()->count());
        $this->assertSame(5, DB::table('audit_events')->where('action', 'member.deleted')->count());
    }

    public function test_member_deletion_changes_nothing_when_a_name_is_not_found(): void
    {
        $election = $this->createElection();
        $voter = $this->createVoter($election, 'ARD-2026-101', 'a@example.test', 'Emmanuel Nse', 'Joseph');

        try {
            $this->runMigration('2026_12_11_030000_delete_members_without_valid_email.php');
            $this->fail('The migration should refuse when a listed member is missing.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('Mfon Victor Edet: 0 matching voters', $exception->getMessage());
        }

        $this->assertTrue(User::query()->whereKey($voter->id)->exists());
    }

    public function test_sixty_percent_rule_is_applied_and_positions_are_renumbered_without_gaps(): void
    {
        $election = $this->createElection();
        $election->forceFill(['opens_at' => null, 'closes_at' => null, 'lifecycle' => 'draft', 'approval_rule' => 'majority_of_valid_votes', 'approval_rule_confirmed_at' => now()])->save();
        foreach ([1 => 'PRESIDENT', 2 => 'VICE PRESIDENT', 11 => 'HOUSE OFFICERS REPRESENTATIVE'] as $order => $name) {
            DB::table('positions')->insert(['id' => (string) Str::uuid(), 'election_id' => $election->id, 'name' => $name, 'display_order' => $order, 'created_at' => now(), 'updated_at' => now()]);
        }

        $this->runMigration('2026_12_11_040000_apply_sixty_percent_rule_and_renumber_positions.php');

        $this->assertSame('more_than_60_percent_of_valid_votes', $election->fresh()->approval_rule);
        $this->assertSame(
            ['PRESIDENT' => 1, 'VICE PRESIDENT' => 2, 'HOUSE OFFICERS REPRESENTATIVE' => 3],
            DB::table('positions')->orderBy('display_order')->pluck('display_order', 'name')->map(fn ($order): int => (int) $order)->all(),
        );
    }

    public function test_sixty_percent_migration_refuses_once_voting_has_started(): void
    {
        $election = $this->createElection();

        $this->expectException(\RuntimeException::class);
        $this->runMigration('2026_12_11_040000_apply_sixty_percent_rule_and_renumber_positions.php');
    }

    public function test_sixty_percent_or_more_rule_is_applied_to_an_unlocked_election(): void
    {
        $election = $this->createElection();
        $election->forceFill(['opens_at' => null, 'closes_at' => null, 'lifecycle' => 'draft', 'approval_rule' => 'more_than_60_percent_of_valid_votes', 'approval_rule_confirmed_at' => now()])->save();

        $this->runMigration('2026_12_11_041000_use_sixty_percent_or_more_approval_rule.php');

        $this->assertSame('at_least_60_percent_of_valid_votes', $election->fresh()->approval_rule);
    }

    private function runMigration(string $file): void
    {
        $migration = require database_path('migrations/'.$file);
        $migration->up();
    }

    private function createElection(): Election
    {
        return Election::query()->create([
            'id' => (string) Str::uuid(),
            'title' => 'Test Election',
            'year' => 2026,
            'opens_at' => now()->subHour(),
            'closes_at' => now()->addDay(),
            'timezone' => 'Africa/Lagos',
            'ballot_version' => 'test-v1',
            'lifecycle' => 'open',
            'suspended' => false,
        ]);
    }

    private function createVoter(Election $election, string $memberId, string $email, string $firstName, string $lastName): User
    {
        $voter = User::factory()->create([
            'member_id' => $memberId,
            'email' => $email,
            'first_name' => $firstName,
            'last_name' => $lastName,
            'role' => 'voter',
        ]);

        ElectorEntry::query()->create([
            'id' => (string) Str::uuid(),
            'election_id' => $election->id,
            'user_id' => $voter->id,
            'member_id' => $memberId,
            'eligible' => true,
        ]);

        return $voter;
    }
}
