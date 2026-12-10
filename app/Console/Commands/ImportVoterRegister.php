<?php

namespace App\Console\Commands;

use App\Services\VoterRegisterImportService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

#[Signature('voters:import
    {--members= : Path to the Members register (CSV, XLS or XLSX)}
    {--house-officers= : Path to the House Officers register (CSV, XLS or XLSX)}
    {--corrections= : Private CSV of email corrections (list, row, original_email, email)}
    {--placeholder-missing-emails : Create pending accounts with undeliverable placeholder emails for people with no email}
    {--remove-unlisted : Remove voter accounts that are in neither register (never accounts with voting history)}
    {--keep-member-id-prefix=* : Member ID prefixes of accounts never removed, such as test accounts}
    {--add-to-register : Add every listed voter to the election register as eligible (only before voting starts)}
    {--year=2026 : Election year whose register is updated}
    {--member-id-prefix=ARD-2026- : Prefix for the member IDs of new accounts}
    {--apply : Write the changes. Without it the command is a dry run and changes nothing}')]
#[Description('Import the Members and House Officers voter registers (dry run unless --apply is given)')]
class ImportVoterRegister extends Command
{
    public function handle(VoterRegisterImportService $importer): int
    {
        $members = $this->option('members');
        $houseOfficers = $this->option('house-officers');
        if (! is_string($members) || ! is_string($houseOfficers)) {
            $this->error('Both --members and --house-officers are required.');

            return self::FAILURE;
        }

        $apply = (bool) $this->option('apply');
        $privateFolder = Storage::disk('local')->path('voter-imports');

        try {
            $result = $importer->run(
                ['members' => $members, 'house_officers' => $houseOfficers],
                [
                    'corrections' => $this->option('corrections') ?: null,
                    'placeholder_missing_emails' => (bool) $this->option('placeholder-missing-emails'),
                    'remove_unlisted' => (bool) $this->option('remove-unlisted'),
                    'keep_member_id_prefixes' => array_values(array_filter((array) $this->option('keep-member-id-prefix'))),
                    'add_to_register' => (bool) $this->option('add-to-register'),
                    'register_year' => (int) $this->option('year'),
                    'member_id_prefix' => (string) $this->option('member-id-prefix'),
                    'backup_directory' => $privateFolder.'/backups',
                ],
                $apply,
            );
        } catch (InvalidArgumentException|ValidationException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info($apply ? 'Voter register import applied.' : 'Dry run: nothing was written. Add --apply to write these changes.');
        $this->newLine();

        $this->table(
            ['List', 'Named rows', 'Ignored blank rows', 'Corrected', 'New', 'Updated', 'Unchanged', 'Pending email', 'Conflicts', 'Rejected'],
            collect($result['summary'])->map(fn (array $counts, string $list): array => [
                $list === 'members' ? 'Members' : 'House Officers',
                ...array_values($counts),
            ])->values()->all(),
        );

        $removal = $result['removal'];
        $this->line(sprintf(
            'Unlisted voter accounts: %d to remove, %d kept by prefix, %d protected.',
            count($removal['remove']),
            $removal['kept'],
            count($removal['protected']),
        ));

        if ($result['register'] !== null) {
            if ($result['register']['election_id'] === null) {
                $this->warn('No election exists for that year; the register was not changed.');
            } elseif ($result['register']['locked']) {
                $this->warn('Voting has started or ballots are stored; the register was not changed.');
            } elseif (isset($result['register_result'])) {
                $this->line("Register entries added or re-enabled: {$result['register_result']['added_or_enabled']}.");
            } else {
                $this->line('Every listed voter will be added to the register as eligible.');
            }
        }

        if ($result['issues'] !== []) {
            $this->newLine();
            $this->warn('Rows not imported:');
            $this->table(['List', 'Row', 'Status', 'Reason'], array_map(
                fn (array $issue): array => [$issue['list'], $issue['row'], $issue['status'], $issue['reason']],
                $result['issues'],
            ));
        }

        if ($result['warnings'] !== []) {
            $this->newLine();
            $this->warn('Warnings (imported, but worth checking):');
            $this->table(['List', 'Row', 'Warning'], array_map(
                fn (array $warning): array => [$warning['list'], $warning['row'], $warning['reason']],
                $result['warnings'],
            ));
        }

        if ($removal['protected'] !== []) {
            $this->newLine();
            $this->warn('Unlisted accounts that were kept because they are protected:');
            $this->table(['Member ID', 'Reason'], array_map(
                fn (array $account): array => [$account['member_id'], $account['reason']],
                $removal['protected'],
            ));
        }

        $reportPath = $this->writeReport($result, $privateFolder.'/reports', $apply);
        $this->newLine();
        $this->line("Private report (no email addresses): {$reportPath}");

        if ($result['complete']) {
            $this->info('Register complete: every named row was imported with a confirmed email.');
        } else {
            $this->warn('Register NOT complete: resolve the rows above and the pending emails, then run the import again.');
        }

        return self::SUCCESS;
    }

    /**
     * Row-level report for administrators, kept in private storage. It holds
     * names and outcomes, never email addresses.
     *
     * @param  array<string, mixed>  $result
     */
    private function writeReport(array $result, string $directory, bool $apply): string
    {
        if (! is_dir($directory)) {
            mkdir($directory, 0700, true);
        }

        $path = $directory.'/voter-import-'.($apply ? 'applied' : 'dry-run').'-'.now()->format('Ymd-His').'.csv';
        $handle = fopen($path, 'w');
        fputcsv($handle, ['list', 'row', 'outcome', 'detail', 'name'], escape: '');

        foreach ($result['creates'] as $entry) {
            fputcsv($handle, [$entry['list'], $entry['row'], $entry['pending'] ? 'pending_email' : 'new', $entry['pending'] ? 'Created without a usable email; sign-in blocked until the real email is set.' : 'New account', $entry['name']], escape: '');
        }
        foreach ($result['updates'] as $update) {
            fputcsv($handle, [$update['entry']['list'], $update['entry']['row'], 'updated', 'Changed: '.implode(', ', array_keys($update['changes'])), $update['entry']['name']], escape: '');
        }
        foreach ($result['issues'] as $issue) {
            fputcsv($handle, [$issue['list'], $issue['row'], $issue['status'], $issue['reason'], $issue['name']], escape: '');
        }
        foreach ($result['warnings'] as $warning) {
            fputcsv($handle, [$warning['list'], $warning['row'], 'warning', $warning['reason'], ''], escape: '');
        }
        foreach ($result['removal']['remove'] as $user) {
            fputcsv($handle, ['unlisted', '', 'removed', $user->member_id, $user->fullName()], escape: '');
        }
        foreach ($result['removal']['protected'] as $account) {
            fputcsv($handle, ['unlisted', '', 'protected', $account['reason'], $account['member_id']], escape: '');
        }

        fclose($handle);
        chmod($path, 0600);

        return $path;
    }
}
