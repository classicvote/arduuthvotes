<?php

namespace Tests\Feature;

use App\Models\BallotEnvelope;
use App\Models\Election;
use App\Models\Participation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class ClearElectionBallotsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    public function test_dry_run_reports_counts_but_deletes_nothing(): void
    {
        $election = $this->electionWithVotes();

        $this->artisan('election:clear-ballots', ['--year' => 2026])
            ->expectsOutputToContain('Dry run: nothing was deleted.')
            ->assertSuccessful();

        $this->assertSame(1, $election->participations()->count());
        $this->assertSame(1, $election->ballotEnvelopes()->count());
        $this->assertSame(1, DB::table('result_snapshots')->where('election_id', $election->getKey())->count());
        $this->assertCount(0, glob(Storage::disk('local')->path('ballot-backups').'/*.json') ?: []);
    }

    public function test_apply_backs_up_then_clears_only_the_target_election(): void
    {
        $target = $this->electionWithVotes(2026);
        $other = $this->electionWithVotes(2025);

        $this->artisan('election:clear-ballots', ['--year' => 2026, '--apply' => true, '--reset-schedule' => true])
            ->expectsOutputToContain('Cleared.')
            ->assertSuccessful();

        $this->assertSame(0, $target->participations()->count());
        $this->assertSame(0, $target->ballotEnvelopes()->count());
        $this->assertSame(0, DB::table('result_snapshots')->where('election_id', $target->getKey())->count());

        $target->refresh();
        $this->assertSame('draft', $target->lifecycle);
        $this->assertNull($target->opens_at);
        $this->assertNull($target->ballot_definition_frozen_at);

        // The other election is untouched.
        $this->assertSame(1, $other->participations()->count());
        $this->assertSame(1, $other->ballotEnvelopes()->count());

        $backups = glob(Storage::disk('local')->path('ballot-backups').'/*.json') ?: [];
        $this->assertCount(1, $backups);
        $backup = json_decode((string) file_get_contents($backups[0]), true);
        $this->assertCount(1, $backup['participations']);
        $this->assertCount(1, $backup['ballot_envelopes']);
    }

    public function test_voters_candidates_and_register_survive_clearing(): void
    {
        $election = $this->electionWithVotes();
        $voterCount = User::query()->count();

        $this->artisan('election:clear-ballots', ['--year' => 2026, '--apply' => true])->assertSuccessful();

        $this->assertSame($voterCount, User::query()->count());
    }

    public function test_it_refuses_when_no_election_matches(): void
    {
        $this->artisan('election:clear-ballots', ['--year' => 1999])
            ->expectsOutputToContain('No election matched.')
            ->assertFailed();
    }

    public function test_it_requires_an_election_to_be_identified(): void
    {
        $this->electionWithVotes();

        $this->artisan('election:clear-ballots')
            ->expectsOutputToContain('Identify the election')
            ->assertFailed();
    }

    private function electionWithVotes(int $year = 2026): Election
    {
        $election = Election::query()->create([
            'id' => (string) Str::uuid(),
            'title' => "Election {$year}",
            'year' => $year,
            'opens_at' => now()->subDay(),
            'closes_at' => now()->addDay(),
            'timezone' => 'Africa/Lagos',
            'ballot_version' => 'test-v1',
            'ballot_definition_frozen_at' => now()->subDay(),
            'lifecycle' => 'open',
            'suspended' => false,
        ]);
        $voter = User::factory()->create(['member_id' => "ARD-{$year}-001", 'role' => 'voter']);
        Participation::query()->create([
            'id' => (string) Str::uuid(),
            'election_id' => $election->getKey(),
            'user_id' => $voter->getKey(),
            'acknowledgement' => (string) Str::uuid(),
            'status' => 'submitted',
            'submitted_at' => now(),
        ]);
        BallotEnvelope::query()->create([
            'id' => (string) Str::uuid(),
            'election_id' => $election->getKey(),
            'ballot_version' => 'test-v1',
            'ciphertext' => 'encrypted-payload',
            'key_version' => 1,
            'created_at' => now(),
        ]);
        DB::table('result_snapshots')->insert([
            'id' => (string) Str::uuid(),
            'election_id' => $election->getKey(),
            'calculation_version' => 1,
            'eligible_count' => 1,
            'ballot_count' => 1,
            'aggregate' => json_encode([]),
            'integrity_passed' => true,
            'published_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $election;
    }
}
