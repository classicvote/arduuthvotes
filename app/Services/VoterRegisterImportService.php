<?php

namespace App\Services;

use App\Models\Election;
use App\Models\ElectorEntry;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Imports the two voter registers (Members and House Officers). The category
 * of every person comes only from the list they appear in. People are matched
 * to existing accounts by exact normalised email, never by name.
 */
class VoterRegisterImportService
{
    /**
     * Import list key => member type.
     *
     * @var array<string, string>
     */
    public const LISTS = [
        'members' => 'member',
        'house_officers' => 'house_officer',
    ];

    public const PLACEHOLDER_DOMAIN = 'pending.invalid';

    private const NAME_HEADINGS = ['nameofeligiblevoters', 'nameofeligiblevoter', 'name', 'fullname', 'voter', 'votername'];

    private const EMAIL_HEADINGS = ['emailaddresses', 'emailaddress', 'email', 'emails'];

    private const HONORIFICS = ['dr', 'mr', 'mrs', 'ms', 'miss', 'prof'];

    public function __construct(private MemberImportService $spreadsheets) {}

    /**
     * Build the import plan and, when $apply is true, write it in a single
     * transaction. A dry run never writes.
     *
     * @param  array{members: string, house_officers: string}  $paths
     * @param  array{corrections?: ?string, placeholder_missing_emails?: bool, remove_unlisted?: bool, keep_member_id_prefixes?: list<string>, add_to_register?: bool, register_year?: int, member_id_prefix?: string, backup_directory?: ?string}  $options
     * @return array<string, mixed>
     */
    public function run(array $paths, array $options, bool $apply): array
    {
        $options = [
            'corrections' => null,
            'placeholder_missing_emails' => false,
            'remove_unlisted' => false,
            'keep_member_id_prefixes' => [],
            'add_to_register' => false,
            'register_year' => 2026,
            'member_id_prefix' => 'ARD-2026-',
            'backup_directory' => null,
            ...$options,
        ];

        $rows = $this->readLists($paths, $options);

        if (! $apply) {
            return $this->plan($rows, $options, lock: false);
        }

        return DB::transaction(function () use ($rows, $options): array {
            $plan = $this->plan($rows, $options, lock: true);
            $this->backup($plan, $options['backup_directory']);
            $this->write($plan, $options);
            $plan['written'] = true;

            return $plan;
        });
    }

    /**
     * Remove invisible formatting characters (left-to-right marks, zero-width
     * spaces, word joiners, byte-order marks) and collapse whitespace.
     */
    public static function clean(string $value): string
    {
        $value = (string) preg_replace('/[\x{200B}-\x{200F}\x{2060}-\x{2064}\x{FEFF}\x{202A}-\x{202E}\x{00AD}]/u', '', $value);
        $value = (string) preg_replace('/[\x{00A0}\s]+/u', ' ', $value);

        return trim($value);
    }

    public static function normaliseEmail(string $value): string
    {
        return Str::lower((string) preg_replace('/\s+/', '', self::clean($value)));
    }

    public static function isPlaceholderEmail(string $email): bool
    {
        return str_ends_with(Str::lower($email), '@'.self::PLACEHOLDER_DOMAIN);
    }

    /**
     * Split a register name into first and last names. "SURNAME, Dr. FIRST
     * MIDDLE" puts the surname before the comma; otherwise the last word is the
     * last name. Honorifics are dropped and names are stored in title case.
     *
     * @return array{first_name: string, last_name: string}|null
     */
    public static function splitName(string $name): ?array
    {
        $name = (string) preg_replace('/[`´]/u', '', self::clean($name));
        $words = fn (string $part): array => array_values(array_filter(
            preg_split('/\s+/', trim($part, ' ,')) ?: [],
            fn (string $word): bool => $word !== '' && ! in_array(rtrim(Str::lower($word), '.'), self::HONORIFICS, true),
        ));

        if (str_contains($name, ',')) {
            [$surname, $rest] = explode(',', $name, 2);
            $last = $words($surname);
            $first = $words(str_replace(',', ' ', $rest));
        } else {
            $first = $words($name);
            $last = $first === [] ? [] : [array_pop($first)];
        }

        if ($first === [] || $last === []) {
            return null;
        }

        $titleCase = fn (array $parts): string => mb_convert_case(mb_strtolower(implode(' ', $parts)), MB_CASE_TITLE);

        return ['first_name' => $titleCase($first), 'last_name' => $titleCase($last)];
    }

    /**
     * @param  array{members: string, house_officers: string}  $paths
     * @param  array<string, mixed>  $options
     * @return list<array<string, mixed>>
     */
    private function readLists(array $paths, array $options): array
    {
        $corrections = $options['corrections'] ? $this->readCorrections($options['corrections']) : [];
        $rows = [];

        foreach (self::LISTS as $list => $memberType) {
            $path = $paths[$list] ?? null;
            if (! is_string($path) || ! is_file($path)) {
                throw new InvalidArgumentException("The {$list} file could not be found.");
            }

            $values = $this->spreadsheets->readSpreadsheet($path, pathinfo($path, PATHINFO_EXTENSION));
            $header = array_map(fn (mixed $value): string => (string) preg_replace('/[^a-z]/', '', Str::lower(self::clean((string) $value))), $values[0] ?? []);
            $nameColumn = $this->findColumn($header, self::NAME_HEADINGS);
            $emailColumn = $this->findColumn($header, self::EMAIL_HEADINGS);
            if ($nameColumn === null || $emailColumn === null) {
                throw new InvalidArgumentException("The {$list} file needs a voter name column and an email column.");
            }

            $commaNames = 0;
            $listRows = [];
            foreach (array_slice($values, 1) as $index => $line) {
                $rowNumber = $index + 2;
                $name = self::clean((string) ($line[$nameColumn] ?? ''));
                $rawEmail = (string) ($line[$emailColumn] ?? '');
                $email = self::normaliseEmail($rawEmail);
                $correction = $corrections["{$list}:{$rowNumber}"] ?? null;
                unset($corrections["{$list}:{$rowNumber}"]);
                $commaNames += str_contains($name, ',') ? 1 : 0;

                $listRows[] = [
                    'list' => $list,
                    'member_type' => $memberType,
                    'row' => $rowNumber,
                    'name' => $name,
                    'source_email' => $email,
                    'correction' => $correction,
                ];
            }

            $namedRows = count(array_filter($listRows, fn (array $row): bool => $row['name'] !== ''));
            foreach ($listRows as $row) {
                $row['comma_names_expected'] = $namedRows > 0 && $commaNames * 2 > $namedRows;
                $rows[] = $row;
            }
        }

        foreach (array_keys($corrections) as $unused) {
            throw new InvalidArgumentException("The correction for {$unused} does not refer to a row in the supplied files.");
        }

        return $rows;
    }

    /**
     * Private corrections file with the columns list, row, original_email and
     * email. original_email must equal the source cell (blank when the source
     * was blank) so a correction can never land on a different person.
     *
     * @return array<string, array{original: string, email: string}>
     */
    private function readCorrections(string $path): array
    {
        $values = $this->spreadsheets->readSpreadsheet($path, pathinfo($path, PATHINFO_EXTENSION));
        $header = array_map(fn (mixed $value): string => Str::snake(self::clean((string) $value)), $values[0] ?? []);
        $columns = array_flip($header);
        foreach (['list', 'row', 'original_email', 'email'] as $required) {
            if (! isset($columns[$required])) {
                throw new InvalidArgumentException('The corrections file needs list, row, original_email and email columns.');
            }
        }

        $corrections = [];
        foreach (array_slice($values, 1) as $line) {
            $list = Str::snake(self::clean((string) ($line[$columns['list']] ?? '')));
            $row = (int) ($line[$columns['row']] ?? 0);
            if ($list === '' && $row === 0) {
                continue;
            }
            if (! isset(self::LISTS[$list]) || $row < 2) {
                throw new InvalidArgumentException('Each correction needs a list (members or house_officers) and a source row number.');
            }

            $corrections["{$list}:{$row}"] = [
                'original' => self::normaliseEmail((string) ($line[$columns['original_email']] ?? '')),
                'email' => self::normaliseEmail((string) ($line[$columns['email']] ?? '')),
            ];
        }

        return $corrections;
    }

    /**
     * @param  list<string>  $header
     * @param  list<string>  $candidates
     */
    private function findColumn(array $header, array $candidates): ?int
    {
        foreach ($candidates as $candidate) {
            $column = array_search($candidate, $header, true);
            if ($column !== false) {
                return $column;
            }
        }

        return null;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    private function plan(array $rows, array $options, bool $lock): array
    {
        $issues = [];
        $warnings = [];
        $entries = [];
        $summary = array_fill_keys(array_keys(self::LISTS), [
            'named_rows' => 0, 'ignored_placeholders' => 0, 'corrected' => 0, 'new' => 0, 'updated' => 0,
            'unchanged' => 0, 'pending_email' => 0, 'conflicts' => 0, 'rejected' => 0,
        ]);

        foreach ($rows as $row) {
            $list = $row['list'];
            if ($row['name'] === '' && $row['source_email'] === '') {
                $summary[$list]['ignored_placeholders']++;

                continue;
            }

            $summary[$list]['named_rows']++;
            $reject = function (string $status, string $reason) use (&$issues, &$summary, $row, $list): void {
                $issues[] = ['list' => $list, 'row' => $row['row'], 'status' => $status, 'reason' => $reason, 'name' => $row['name']];
                $summary[$list][$status === 'conflict' ? 'conflicts' : 'rejected']++;
            };

            if ($row['name'] === '') {
                $reject('rejected', 'Email without a name.');

                continue;
            }

            $names = self::splitName($row['name']);
            if ($names === null) {
                $reject('rejected', 'The name could not be split into first and last names.');

                continue;
            }

            if ($row['comma_names_expected'] && ! str_contains($row['name'], ',')) {
                $warnings[] = ['list' => $list, 'row' => $row['row'], 'reason' => 'Surname order is uncertain (no comma); last word used as the last name.'];
            }

            $email = $row['source_email'];
            $pending = false;
            if ($row['correction'] !== null) {
                if ($row['correction']['original'] !== $row['source_email']) {
                    $reject('conflict', 'The correction does not match the email in the source row.');

                    continue;
                }
                $email = $row['correction']['email'];
                $summary[$list]['corrected']++;
            }

            if ($email === '') {
                if (! $options['placeholder_missing_emails']) {
                    $reject('rejected', 'Missing email.');

                    continue;
                }
                $email = 'pending.'.substr(hash('sha256', $list.'|'.Str::lower($row['name'])), 0, 16).'@'.self::PLACEHOLDER_DOMAIN;
                $pending = true;
            } elseif (! $this->isUsableEmail($email)) {
                $reject('rejected', 'Email format is not valid.');

                continue;
            }

            $entries[] = [...$row, ...$names, 'email' => $email, 'pending' => $pending];
        }

        // Duplicate emails anywhere in either list are conflicts on every occurrence.
        $emailCounts = array_count_values(array_column($entries, 'email'));
        $nameCounts = array_count_values(array_map(fn (array $entry): string => Str::lower($entry['first_name'].' '.$entry['last_name']), $entries));
        $accepted = [];
        foreach ($entries as $entry) {
            if ($emailCounts[$entry['email']] > 1) {
                $issues[] = ['list' => $entry['list'], 'row' => $entry['row'], 'status' => 'conflict', 'reason' => 'The same email appears more than once across the lists.', 'name' => $entry['name']];
                $summary[$entry['list']]['conflicts']++;

                continue;
            }
            if ($nameCounts[Str::lower($entry['first_name'].' '.$entry['last_name'])] > 1) {
                $warnings[] = ['list' => $entry['list'], 'row' => $entry['row'], 'reason' => 'The same name appears more than once; imported as separate people because the emails differ.'];
            }
            $accepted[] = $entry;
        }

        $usersQuery = User::query()->whereIn(DB::raw('LOWER(email)'), array_column($accepted, 'email'));
        $existing = ($lock ? $usersQuery->lockForUpdate() : $usersQuery)->get()->keyBy(fn (User $user): string => Str::lower($user->email));

        $creates = [];
        $updates = [];
        $listedUserIds = [];
        foreach ($accepted as $entry) {
            $user = $existing->get($entry['email']);
            if ($user === null) {
                $creates[] = $entry;
                $summary[$entry['list']][$entry['pending'] ? 'pending_email' : 'new']++;

                continue;
            }

            if ($user->role !== 'voter') {
                $issues[] = ['list' => $entry['list'], 'row' => $entry['row'], 'status' => 'conflict', 'reason' => 'The email belongs to an account that is not a voter.', 'name' => $entry['name']];
                $summary[$entry['list']]['conflicts']++;

                continue;
            }

            if ($user->member_type !== null && $user->member_type !== $entry['member_type']) {
                $issues[] = ['list' => $entry['list'], 'row' => $entry['row'], 'status' => 'conflict', 'reason' => 'The account is already registered in the other category.', 'name' => $entry['name']];
                $summary[$entry['list']]['conflicts']++;

                continue;
            }

            $listedUserIds[] = $user->id;
            $changes = array_filter([
                'first_name' => $user->first_name !== $entry['first_name'] ? $entry['first_name'] : null,
                'last_name' => $user->last_name !== $entry['last_name'] ? $entry['last_name'] : null,
                'member_type' => $user->member_type !== $entry['member_type'] ? $entry['member_type'] : null,
            ], fn (?string $value): bool => $value !== null);

            if ($changes === []) {
                $summary[$entry['list']][$entry['pending'] ? 'pending_email' : 'unchanged']++;

                continue;
            }

            $updates[] = ['user' => $user, 'changes' => $changes, 'entry' => $entry];
            $summary[$entry['list']][$entry['pending'] ? 'pending_email' : 'updated']++;
        }

        $removal = $options['remove_unlisted']
            ? $this->planRemoval($listedUserIds, $accepted, $options['keep_member_id_prefixes'], $lock)
            : ['remove' => [], 'protected' => [], 'kept' => 0];

        $register = $options['add_to_register']
            ? $this->planRegister($options['register_year'], $lock)
            : null;

        return [
            'written' => false,
            'summary' => $summary,
            'issues' => $issues,
            'warnings' => $warnings,
            'creates' => $creates,
            'updates' => $updates,
            'listedUserIds' => $listedUserIds,
            'removal' => $removal,
            'register' => $register,
            'complete' => $issues === [] && array_sum(array_column($summary, 'pending_email')) === 0,
        ];
    }

    private function isUsableEmail(string $email): bool
    {
        return Validator::make(['email' => $email], ['email' => ['required', 'email:rfc', 'max:255']])->passes()
            && preg_match('/@[^@\s]+\.[a-z]{2,}$/i', $email) === 1
            && ! self::isPlaceholderEmail($email);
    }

    /**
     * Voter accounts that appear in neither list. Test accounts are kept by
     * member-ID prefix. Accounts with voting history, or on the register of an
     * election whose ballot configuration is locked, are never removed.
     *
     * @param  list<int>  $listedUserIds
     * @param  list<array<string, mixed>>  $accepted
     * @param  list<string>  $keepPrefixes
     * @return array{remove: list<User>, protected: list<array{member_id: ?string, reason: string}>, kept: int}
     */
    private function planRemoval(array $listedUserIds, array $accepted, array $keepPrefixes, bool $lock): array
    {
        $acceptedEmails = array_column($accepted, 'email');
        $query = User::query()->where('role', 'voter')->whereNotIn('id', $listedUserIds)->with('electorEntries');
        $candidates = ($lock ? $query->lockForUpdate() : $query)->get()
            ->reject(fn (User $user): bool => in_array(Str::lower($user->email), $acceptedEmails, true));
        $lockedElectionIds = Election::query()->get()
            ->filter(fn (Election $election): bool => $election->ballotConfigurationIsLocked())
            ->modelKeys();

        $remove = [];
        $protected = [];
        $kept = 0;
        foreach ($candidates as $user) {
            if ($keepPrefixes !== [] && Str::startsWith((string) $user->member_id, $keepPrefixes)) {
                $kept++;

                continue;
            }

            if ($user->participations()->exists()) {
                $protected[] = ['member_id' => $user->member_id, 'reason' => 'Has voting history; not removed.'];

                continue;
            }

            if ($user->electorEntries->whereIn('election_id', $lockedElectionIds)->isNotEmpty()) {
                $protected[] = ['member_id' => $user->member_id, 'reason' => 'On the register of an election that has opened or holds ballots; not removed.'];

                continue;
            }

            $remove[] = $user;
        }

        return ['remove' => $remove, 'protected' => $protected, 'kept' => $kept];
    }

    /**
     * @return array{election_id: ?string, locked: bool}
     */
    private function planRegister(int $year, bool $lock): array
    {
        $query = Election::query()->where('year', $year);
        $election = ($lock ? $query->lockForUpdate() : $query)->first();

        return [
            'election_id' => $election?->getKey(),
            'locked' => $election === null || $election->ballotConfigurationIsLocked(),
        ];
    }

    /**
     * @param  array<string, mixed>  $plan
     */
    private function backup(array $plan, ?string $directory): void
    {
        if ($directory === null) {
            return;
        }

        if (! is_dir($directory) && ! mkdir($directory, 0700, true) && ! is_dir($directory)) {
            throw new InvalidArgumentException('The private backup folder could not be created.');
        }

        $removedIds = array_map(fn (User $user): int => $user->id, $plan['removal']['remove']);
        $snapshot = [
            'taken_at' => now()->toIso8601String(),
            'removed_users' => DB::table('users')->whereIn('id', $removedIds)->get()->map(fn ($row): array => (array) $row)->all(),
            'removed_elector_entries' => DB::table('elector_entries')->whereIn('user_id', $removedIds)->get()->map(fn ($row): array => (array) $row)->all(),
            'updated_users_before' => array_map(fn (array $update): array => [
                'id' => $update['user']->id,
                'first_name' => $update['user']->first_name,
                'last_name' => $update['user']->last_name,
                'member_type' => $update['user']->member_type,
            ], $plan['updates']),
        ];

        $path = rtrim($directory, '/').'/voter-import-backup-'.now()->format('Ymd-His').'.json';
        file_put_contents($path, json_encode($snapshot, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
        chmod($path, 0600);
    }

    /**
     * @param  array<string, mixed>  $plan
     * @param  array<string, mixed>  $options
     */
    private function write(array &$plan, array $options): void
    {
        // Taken before removals so a removed person's member ID is never reused.
        $nextNumber = $this->nextMemberNumber($options['member_id_prefix']);

        foreach ($plan['removal']['remove'] as $user) {
            DB::table('sessions')->where('user_id', $user->id)->delete();
            DB::table('password_reset_tokens')->where('email', $user->email)->delete();
            $user->electorEntries()->delete();
            $user->delete();
        }

        foreach ($plan['updates'] as $update) {
            $update['user']->forceFill($update['changes'])->save();
        }

        $createdIds = [];
        foreach ($plan['creates'] as $entry) {
            $user = new User;
            $user->forceFill([
                'first_name' => $entry['first_name'],
                'last_name' => $entry['last_name'],
                'email' => $entry['email'],
                'member_id' => $options['member_id_prefix'].str_pad((string) $nextNumber++, 3, '0', STR_PAD_LEFT),
                'role' => 'voter',
                'member_type' => $entry['member_type'],
                'password' => Str::password(48),
                'must_change_password' => true,
            ])->save();
            $createdIds[] = $user->id;
        }

        $plan['register_result'] = null;
        if ($plan['register'] !== null && $plan['register']['election_id'] !== null && ! $plan['register']['locked']) {
            $added = 0;
            foreach (User::query()->whereIn('id', [...$plan['listedUserIds'], ...$createdIds])->get() as $user) {
                $entry = ElectorEntry::query()->firstOrNew(['election_id' => $plan['register']['election_id'], 'user_id' => $user->id]);
                if ($entry->exists && $entry->eligible && $entry->member_id === $user->member_id) {
                    continue;
                }
                if (! $entry->exists) {
                    $entry->id = (string) Str::uuid();
                }
                $entry->member_id = $user->member_id;
                $entry->eligible = true;
                $entry->save();
                $added++;
            }
            $plan['register_result'] = ['added_or_enabled' => $added];
        }
    }

    /**
     * The next unused sequence number for member IDs that start with the prefix.
     */
    public function nextMemberNumber(string $prefix): int
    {
        $highest = User::query()
            ->where('member_id', 'like', $prefix.'%')
            ->pluck('member_id')
            ->map(fn (string $memberId): int => (int) substr($memberId, strlen($prefix)))
            ->max();

        return ((int) $highest) + 1;
    }
}
