<?php

namespace App\Console\Commands;

use App\Models\Election;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Clears the cast-vote records of one election: participations, ballot
 * envelopes and the cached result snapshot. It is meant for removing test
 * ballots before a real election. It never touches voters, candidates,
 * positions or any other election, it always takes a backup first, and it is a
 * dry run unless --apply is given. Individual ballot choices are never printed
 * or logged.
 */
#[Signature('election:clear-ballots
    {--year= : The election year whose votes to clear}
    {--election= : The election id to clear (use instead of --year)}
    {--reset-schedule : Also return the election to draft and unfreeze its ballot definition}
    {--apply : Actually delete. Without it the command only reports what it would delete}')]
#[Description('Clear an election\'s cast-vote records (test ballots) after taking a backup; dry run unless --apply')]
class ClearElectionBallots extends Command
{
    public function handle(): int
    {
        $election = $this->resolveElection();
        if ($election === null) {
            return self::FAILURE;
        }

        $participations = $election->participations()->count();
        $ballots = $election->ballotEnvelopes()->count();
        $snapshots = DB::table('result_snapshots')->where('election_id', $election->getKey())->count();

        $this->info("Election: {$election->title} ({$election->year}) [{$election->getKey()}]");
        $this->table(
            ['Record', 'Rows to clear'],
            [['participations', $participations], ['ballot_envelopes', $ballots], ['result_snapshots', $snapshots]],
        );

        if ($participations === 0 && $ballots === 0 && $snapshots === 0) {
            $this->info('There are no vote records for this election. Nothing to clear.');

            return self::SUCCESS;
        }

        if (! $this->option('apply')) {
            $this->warn('Dry run: nothing was deleted. Re-run with --apply to clear these records (a backup is taken first).');

            return self::SUCCESS;
        }

        $backupPath = $this->backup($election);
        $this->line("Backup written to: {$backupPath}");

        DB::transaction(function () use ($election): void {
            DB::table('result_snapshots')->where('election_id', $election->getKey())->delete();
            $election->ballotEnvelopes()->delete();
            $election->participations()->delete();

            if ($this->option('reset-schedule')) {
                $election->forceFill([
                    'lifecycle' => 'draft',
                    'suspended' => false,
                    'opens_at' => null,
                    'closes_at' => null,
                    'ballot_definition' => null,
                    'ballot_definition_frozen_at' => null,
                ])->save();
            }
        });

        $this->info('Cleared. The election, its positions, candidates and voter register were not touched.');
        if ($this->option('reset-schedule')) {
            $this->info('The election was returned to draft with no schedule and an unfrozen ballot definition.');
        }

        return self::SUCCESS;
    }

    private function resolveElection(): ?Election
    {
        $id = $this->option('election');
        $year = $this->option('year');

        if ($id !== null && $year !== null) {
            $this->error('Pass either --year or --election, not both.');

            return null;
        }

        $query = Election::query();
        if ($id !== null) {
            $query->whereKey($id);
        } elseif ($year !== null) {
            $query->where('year', (int) $year);
        } else {
            $this->error('Identify the election with --year or --election.');

            return null;
        }

        $matches = $query->get();
        if ($matches->count() !== 1) {
            $this->error($matches->isEmpty()
                ? 'No election matched. Clearing is refused unless exactly one election is identified.'
                : 'More than one election matched; use --election with the exact id.');

            return null;
        }

        return $matches->first();
    }

    /**
     * Back up every vote record to private storage before deletion. The backup
     * holds the encrypted ballot payloads as stored; it is never printed and
     * stays outside the web root and out of Git.
     */
    private function backup(Election $election): string
    {
        $directory = Storage::disk('local')->path('ballot-backups');
        if (! is_dir($directory)) {
            mkdir($directory, 0700, true);
        }

        $snapshot = [
            'taken_at' => now()->toIso8601String(),
            'election' => $election->only(['id', 'title', 'year', 'lifecycle', 'opens_at', 'closes_at']),
            'participations' => DB::table('participations')->where('election_id', $election->getKey())->get()->map(fn ($row): array => (array) $row)->all(),
            'ballot_envelopes' => DB::table('ballot_envelopes')->where('election_id', $election->getKey())->get()->map(fn ($row): array => (array) $row)->all(),
            'result_snapshots' => DB::table('result_snapshots')->where('election_id', $election->getKey())->get()->map(fn ($row): array => (array) $row)->all(),
        ];

        $path = $directory.'/ballots-'.$election->year.'-'.now()->format('Ymd-His').'.json';
        file_put_contents($path, json_encode($snapshot, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
        chmod($path, 0600);

        return $path;
    }
}
