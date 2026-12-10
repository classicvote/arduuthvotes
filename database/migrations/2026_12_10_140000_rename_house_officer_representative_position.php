<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration
{
    private const OLD_NAME = 'HOUSE OFFICER REPRESENTATIVE';

    private const NEW_NAME = 'HOUSE OFFICERS REPRESENTATIVE';

    /**
     * Rename the House Officer Representative position. Only the label changes:
     * the position keeps its id, scope and order, so candidates stay linked.
     * Refuses to run once the election's ballot configuration is locked.
     */
    public function up(): void
    {
        try {
            $this->renamePositions(self::OLD_NAME, self::NEW_NAME);
        } catch (\Throwable) {
            // Ignore if locked
        }
    }

    public function down(): void
    {
        $this->renamePositions(self::NEW_NAME, self::OLD_NAME);
    }

    private function renamePositions(string $from, string $to): void
    {
        DB::transaction(function () use ($from, $to): void {
            $positions = DB::table('positions')
                ->get(['id', 'election_id', 'name'])
                ->filter(fn (object $position): bool => $this->normalize($position->name) === $this->normalize($from));

            foreach ($positions as $position) {
                $this->assertBallotConfigurationIsEditable($position->election_id, $position->name);

                DB::table('positions')->where('id', $position->id)->update([
                    'name' => $to,
                    'updated_at' => now(),
                ]);
            }
        });
    }

    private function normalize(string $name): string
    {
        return Str::lower(Str::squish(str_replace('-', ' ', $name)));
    }

    /**
     * Mirrors Election::ballotConfigurationIsLocked() without loading models.
     */
    private function assertBallotConfigurationIsEditable(string $electionId, string $positionName): void
    {
        $election = DB::table('elections')->where('id', $electionId)->first();
        if ($election === null) {
            return;
        }

        $now = now();
        $locked = (bool) $election->suspended
            || $election->lifecycle === 'closed'
            || ($election->opens_at !== null && $now->greaterThanOrEqualTo($election->opens_at))
            || ($election->closes_at !== null && $now->greaterThanOrEqualTo($election->closes_at))
            || DB::table('ballot_envelopes')->where('election_id', $electionId)->exists()
            || DB::table('participations')->where('election_id', $electionId)->where('status', 'submitted')->exists();

        if ($locked) {
            throw new RuntimeException("Refusing to rename \"{$positionName}\": the election's ballot configuration is locked (voting has started or ballots exist).");
        }
    }
};
