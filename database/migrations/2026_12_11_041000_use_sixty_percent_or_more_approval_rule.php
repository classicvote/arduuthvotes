<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Switch the 2026 election to "60% or more of valid votes" for single-candidate
     * positions (exactly 60% is approved). Refuses to run once the ballot
     * configuration is locked (voting started or ballots exist).
     */
    public function up(): void
    {
        DB::transaction(function (): void {
            $election = DB::table('elections')->where('year', 2026)->lockForUpdate()->first();
            if ($election === null) {
                return;
            }

            $now = now();
            $locked = (bool) $election->suspended
                || $election->lifecycle === 'closed'
                || ($election->opens_at !== null && $now->greaterThanOrEqualTo($election->opens_at))
                || ($election->closes_at !== null && $now->greaterThanOrEqualTo($election->closes_at))
                || DB::table('ballot_envelopes')->where('election_id', $election->id)->exists()
                || DB::table('participations')->where('election_id', $election->id)->where('status', 'submitted')->exists();

            if ($locked) {
                throw new RuntimeException('Refusing to change the approval rule: the 2026 election\'s ballot configuration is locked (voting has started or ballots exist). Reset the schedule first.');
            }

            DB::table('elections')->where('id', $election->id)->update([
                'approval_rule' => 'at_least_60_percent_of_valid_votes',
                'approval_rule_confirmed_at' => $now,
                'ballot_definition' => null,
                'ballot_definition_frozen_at' => null,
                'updated_at' => $now,
            ]);
        });
    }

    /**
     * The earlier rule is not restored automatically.
     */
    public function down(): void
    {
        //
    }
};
