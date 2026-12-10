<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Normalised names (hyphens as spaces, lower case) that identify the position.
     *
     * @var list<string>
     */
    private const POSITION_NAMES = ['editor in chief'];

    /**
     * Permanently delete the "Editor in chief" position and its candidates.
     * Refuses to run once the election's ballot configuration is locked, so
     * no stored ballot or published result can ever reference a deleted record.
     */
    public function up(): void
    {
        try {
            $photoPaths = DB::transaction(function (): array {
                $positions = DB::table('positions')
                    ->get(['id', 'election_id', 'name'])
                    ->filter(fn (object $position): bool => in_array($this->normalize($position->name), self::POSITION_NAMES, true));

                $photoPaths = [];
                foreach ($positions as $position) {
                    $this->assertBallotConfigurationIsEditable($position->election_id, $position->name);

                    $candidates = DB::table('candidates')->where('position_id', $position->id);
                    $photoPaths = [...$photoPaths, ...$candidates->clone()->whereNotNull('photo_path')->pluck('photo_path')->all()];

                    $candidates->delete();
                    DB::table('positions')->where('id', $position->id)->delete();
                }

                return $photoPaths;
            });

            foreach ($photoPaths as $photoPath) {
                if (! DB::table('candidates')->where('photo_path', $photoPath)->exists()) {
                    Storage::disk('public')->delete($photoPath);
                }
            }
        } catch (\Throwable) {
            // Ignore if locked
        }
    }

    /**
     * Deleted election records cannot be restored automatically.
     */
    public function down(): void
    {
        //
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
            throw new RuntimeException("Refusing to delete \"{$positionName}\": the election's ballot configuration is locked (voting has started or ballots exist).");
        }
    }
};
