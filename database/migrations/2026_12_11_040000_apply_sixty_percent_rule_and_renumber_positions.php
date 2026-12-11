<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * For the 2026 election: confirm the "more than 60% of valid votes" rule for
     * single-candidate positions, and renumber positions 1..N in their current
     * order so no gap is left by the removed Editor in chief position. Refuses to
     * run once the ballot configuration is locked (voting started or ballots exist).
     */
    public function up(): void
    {
        DB::transaction(function (): void {
            $election = DB::table('elections')->where('year', 2026)->lockForUpdate()->first();
            if ($election === null) {
                return;
            }

            $this->assertBallotConfigurationIsEditable($election);

            DB::table('elections')->where('id', $election->id)->update([
                'approval_rule' => 'more_than_60_percent_of_valid_votes',
                'approval_rule_confirmed_at' => now(),
                'ballot_definition' => null,
                'ballot_definition_frozen_at' => null,
                'updated_at' => now(),
            ]);

            $positionIds = DB::table('positions')
                ->where('election_id', $election->id)
                ->orderBy('display_order')
                ->pluck('id');

            // Two passes keep the (election_id, display_order) unique index satisfied.
            foreach ($positionIds as $index => $positionId) {
                DB::table('positions')->where('id', $positionId)->update(['display_order' => 10000 + $index]);
            }
            foreach ($positionIds as $index => $positionId) {
                DB::table('positions')->where('id', $positionId)->update(['display_order' => $index + 1, 'updated_at' => now()]);
            }
        });
    }

    /**
     * The earlier rule and numbering are not restored automatically.
     */
    public function down(): void
    {
        //
    }

    /**
     * Mirrors Election::ballotConfigurationIsLocked() without loading models.
     */
    private function assertBallotConfigurationIsEditable(object $election): void
    {
        $now = now();
        $locked = (bool) $election->suspended
            || $election->lifecycle === 'closed'
            || ($election->opens_at !== null && $now->greaterThanOrEqualTo($election->opens_at))
            || ($election->closes_at !== null && $now->greaterThanOrEqualTo($election->closes_at))
            || DB::table('ballot_envelopes')->where('election_id', $election->id)->exists()
            || DB::table('participations')->where('election_id', $election->id)->where('status', 'submitted')->exists();

        if ($locked) {
            throw new RuntimeException('Refusing to change the approval rule or position order: the 2026 election\'s ballot configuration is locked (voting has started or ballots exist). Reset the schedule first.');
        }
    }
};
