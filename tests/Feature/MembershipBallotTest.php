<?php

namespace Tests\Feature;

use App\Models\Candidate;
use App\Models\Election;
use App\Models\Position;
use App\Models\User;
use App\Support\ElectionResults;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\TestCase;

class MembershipBallotTest extends TestCase
{
    use RefreshDatabase;

    public function test_members_never_see_the_house_officer_position_but_house_officers_do(): void
    {
        [$election, $positions] = $this->electionWithPositions();
        $member = $this->voter($election, 'member');
        $houseOfficer = $this->voter($election, 'house_officer');

        $memberBallot = $this->ballotFor($member);
        $this->assertSame(['President'], array_column($memberBallot['positions'], 'name'));

        $officerBallot = $this->ballotFor($houseOfficer);
        $this->assertSame(['President', 'House Officer Representative'], array_column($officerBallot['positions'], 'name'));
        $this->assertSame('house_officers_only', collect($officerBallot['positions'])->firstWhere('name', 'House Officer Representative')['scope']);
    }

    public function test_a_member_cannot_submit_a_vote_for_the_house_officer_position(): void
    {
        [$election, $positions] = $this->electionWithPositions();
        $member = $this->voter($election, 'member');
        $version = $this->ballotFor($member)['version'];

        $this->actingAs($member)
            ->withSession(['election_rules_acknowledged' => true])
            ->from('/review')
            ->post('/ballot', [
                'ballot_version' => $version,
                'submission_token' => (string) Str::uuid(),
                'responses' => [
                    ['position_id' => $positions['president']->id, 'type' => 'candidate', 'candidate_id' => $positions['candidateA']->id],
                    ['position_id' => $positions['houseOfficerRep']->id, 'type' => 'candidate', 'candidate_id' => $positions['repOne']->id],
                ],
            ])
            ->assertSessionHasErrors('responses');

        $this->assertDatabaseCount('ballot_envelopes', 0);
        $this->assertDatabaseCount('participations', 0);
    }

    public function test_acceptance_scenario_counts_the_restricted_position_against_house_officers_only(): void
    {
        [$election, $p] = $this->electionWithPositions();

        $members = collect(range(1, 3))->map(fn (): User => $this->voter($election, 'member'));
        $houseOfficers = collect(range(1, 2))->map(fn (): User => $this->voter($election, 'house_officer'));

        // President: Candidate A = 3, Candidate B = 1, 1 blank. All five vote.
        $this->submit($members[0], [$this->pick($p['president'], $p['candidateA'])]);
        $this->submit($members[1], [$this->pick($p['president'], $p['candidateA'])]);
        $this->submit($members[2], [$this->pick($p['president'], $p['candidateB'])]);
        // House Officers also vote President, and the House Officer Representative:
        // one valid vote and one void (abstention) on the restricted position.
        $this->submit($houseOfficers[0], [
            $this->pick($p['president'], $p['candidateA']),
            $this->pick($p['houseOfficerRep'], $p['repOne']),
        ]);
        $this->submit($houseOfficers[1], [
            $this->abstain($p['president']),
            $this->abstain($p['houseOfficerRep']),
        ]);

        $this->assertDatabaseCount('ballot_envelopes', 5);

        $results = app(ElectionResults::class);
        $summary = $results->summarize($election->fresh());

        $this->assertTrue($summary['integrity']['passed'], implode(' ', $summary['integrity']['issues']));

        $president = collect($summary['positions'])->firstWhere('name', 'President');
        $this->assertSame(4, $president['validVotes']);
        $this->assertSame(1, $president['voidVotes']);
        $votesByName = collect($president['candidates'])->mapWithKeys(fn (array $row): array => [$row['name'] => $row['votes']]);
        $this->assertSame(3, $votesByName['Candidate A']);
        $this->assertSame(1, $votesByName['Candidate B']);

        $rep = collect($summary['positions'])->firstWhere('name', 'House Officer Representative');
        $this->assertSame('house_officers_only', $rep['scope']);
        $this->assertSame(1, $rep['validVotes']);
        $this->assertSame(1, $rep['voidVotes']);
        // The three Members added neither a vote nor a void to the restricted position.
        $this->assertSame(2, $rep['validVotes'] + $rep['voidVotes']);

        // Re-running the count gives identical results.
        $this->assertEquals($summary['positions'], $results->summarize($election->fresh())['positions']);
    }

    public function test_more_house_officer_ballots_than_eligible_house_officers_fails_integrity(): void
    {
        [$election, $p] = $this->electionWithPositions();
        $officer = $this->voter($election, 'house_officer');

        $this->submit($officer, [
            $this->pick($p['president'], $p['candidateA']),
            $this->pick($p['houseOfficerRep'], $p['repOne']),
        ]);

        // Demote the only House Officer to a Member after the ballot is stored:
        // now a House-Officer-style ballot exists with no eligible House Officer.
        $officer->forceFill(['member_type' => 'member'])->save();

        $summary = app(ElectionResults::class)->summarize($election->fresh());
        $this->assertFalse($summary['integrity']['passed']);
        $this->assertStringContainsString('House Officer ballots', implode(' ', $summary['integrity']['issues']));
    }

    /**
     * @return array{0: Election, 1: array<string, Position|Candidate>}
     */
    private function electionWithPositions(): array
    {
        $opensAt = Carbon::now('UTC')->subHour();
        $election = Election::query()->create([
            'id' => (string) Str::uuid(),
            'title' => 'ARD-UUTH Election 2026',
            'year' => 2026,
            'opens_at' => $opensAt,
            'closes_at' => $opensAt->copy()->addHours(4),
            'timezone' => 'Africa/Lagos',
            'ballot_version' => 'test-v3',
            'lifecycle' => 'open',
            'suspended' => false,
            'approval_rule' => 'majority_of_valid_votes',
            'approval_rule_confirmed_at' => $opensAt->copy()->subDay(),
        ]);

        $president = $this->position($election, 'President', 1, Position::SCOPE_GENERAL);
        $candidateA = $this->candidate($president, 'Candidate A', 1);
        $candidateB = $this->candidate($president, 'Candidate B', 2);

        $rep = $this->position($election, 'House Officer Representative', 2, Position::SCOPE_HOUSE_OFFICERS_ONLY);
        $repOne = $this->candidate($rep, 'Rep One', 1);
        $repTwo = $this->candidate($rep, 'Rep Two', 2);

        return [$election, [
            'president' => $president, 'candidateA' => $candidateA, 'candidateB' => $candidateB,
            'houseOfficerRep' => $rep, 'repOne' => $repOne, 'repTwo' => $repTwo,
        ]];
    }

    private function position(Election $election, string $name, int $order, string $scope): Position
    {
        return Position::query()->create([
            'id' => (string) Str::uuid(),
            'election_id' => $election->id,
            'name' => $name,
            'display_order' => $order,
            'included' => true,
            'voting_scope' => $scope,
        ]);
    }

    private function candidate(Position $position, string $name, int $order): Candidate
    {
        return Candidate::query()->create([
            'id' => (string) Str::uuid(),
            'position_id' => $position->id,
            'name' => $name,
            'specialty' => 'Anaesthesiology',
            'display_order' => $order,
            'verified' => true,
        ]);
    }

    private function voter(Election $election, string $memberType): User
    {
        $voter = User::factory()->create([
            'member_id' => 'ARD-2026-'.Str::upper(Str::random(6)),
            'role' => 'voter',
            'must_change_password' => false,
            'password_changed_at' => now(),
        ]);
        $voter->forceFill(['member_type' => $memberType])->save();
        $election->electorEntries()->create([
            'id' => (string) Str::uuid(),
            'user_id' => $voter->id,
            'member_id' => $voter->member_id,
            'eligible' => true,
        ]);

        return $voter;
    }

    /**
     * @return array<string, mixed>
     */
    private function ballotFor(User $voter): array
    {
        return $this->actingAs($voter)
            ->withSession(['election_rules_acknowledged' => true])
            ->get('/ballot')
            ->inertiaProps('ballot');
    }

    /**
     * @param  list<array<string, mixed>>  $responses
     */
    private function submit(User $voter, array $responses): void
    {
        $version = $this->ballotFor($voter)['version'];

        $this->actingAs($voter)
            ->withSession(['election_rules_acknowledged' => true])
            ->from('/review')
            ->post('/ballot', [
                'ballot_version' => $version,
                'submission_token' => (string) Str::uuid(),
                'responses' => $responses,
            ])
            ->assertSessionHasNoErrors();
    }

    /**
     * @return array<string, string>
     */
    private function pick(Position $position, Candidate $candidate): array
    {
        return ['position_id' => $position->id, 'type' => 'candidate', 'candidate_id' => $candidate->id];
    }

    /**
     * @return array<string, string>
     */
    private function abstain(Position $position): array
    {
        return ['position_id' => $position->id, 'type' => 'abstain'];
    }
}
