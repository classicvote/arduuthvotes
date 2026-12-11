<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\AuditEvent;
use App\Models\Election;
use App\Models\ElectorEntry;
use App\Models\User;
use App\Services\MemberImportService;
use App\Services\VoterRegisterImportService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MembersController extends Controller
{
    /**
     * Prefix for member IDs generated for individually added members.
     */
    private const NEW_MEMBER_ID_PREFIX = 'ARD-2026-';

    private const SUBMITTED_BALLOT_BLOCK = 'This member has cast a ballot. Ballots are anonymous and cannot be removed, so deleting the member would leave a ballot with no voter and let them vote again if re-added. Clear the election\'s test ballots first if this was a test vote.';

    private const FINAL_ELECTION_BLOCK = 'This member is on the register of a closed or published election. The register is final once results exist.';

    public function index(Request $request): Response
    {
        $this->authorizeMemberManagement();

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'eligibility' => ['nullable', Rule::in(['all', 'eligible', 'ineligible'])],
            'voting' => ['nullable', Rule::in(['all', 'voted', 'not_voted'])],
            'category' => ['nullable', Rule::in(['all', 'none', ...array_keys(User::MEMBER_TYPES)])],
            'perPage' => ['nullable', 'integer', Rule::in([5, 10, 25, 50])],
        ]);
        $election = Election::query()->where('year', 2026)->first();
        $membersQuery = User::query()->where('role', 'voter');

        if ($search = trim($filters['q'] ?? '')) {
            $search = mb_strtolower($search);
            $membersQuery->where(function (Builder $query) use ($search): void {
                foreach (['first_name', 'last_name', 'email', 'member_id', 'specialty'] as $column) {
                    $query->orWhereRaw("LOWER({$column}) LIKE ?", ['%'.$search.'%']);
                }
            });
        }

        $category = $filters['category'] ?? 'all';
        if ($category === 'none') {
            $membersQuery->whereNull('member_type');
        } elseif ($category !== 'all') {
            $membersQuery->where('member_type', $category);
        }

        if (($filters['eligibility'] ?? 'all') === 'eligible') {
            $election
                ? $membersQuery->whereHas('electorEntries', fn (Builder $query) => $query
                    ->where('election_id', $election->getKey())
                    ->where('eligible', true))
                : $membersQuery->whereRaw('1 = 0');
        } elseif ($election && ($filters['eligibility'] ?? 'all') === 'ineligible') {
            $membersQuery->whereDoesntHave('electorEntries', fn (Builder $query) => $query
                ->where('election_id', $election->getKey())
                ->where('eligible', true));
        }

        if (($filters['voting'] ?? 'all') === 'voted') {
            $election
                ? $membersQuery->whereHas('participations', fn (Builder $query) => $query
                    ->where('election_id', $election->getKey())
                    ->where('status', 'submitted')
                    ->whereNotNull('submitted_at'))
                : $membersQuery->whereRaw('1 = 0');
        } elseif ($election && ($filters['voting'] ?? 'all') === 'not_voted') {
            $membersQuery->whereDoesntHave('participations', fn (Builder $query) => $query
                ->where('election_id', $election->getKey())
                ->where('status', 'submitted')
                ->whereNotNull('submitted_at'));
        }

        $superAdmin = Auth::guard('admin')->user()->isSuperAdmin();
        $elections = $superAdmin ? Election::query()->get() : collect();
        $finalElectionIds = $superAdmin ? $this->finalElectionIds($elections) : [];
        $emailLockedElectionIds = $superAdmin ? $this->emailLockedElectionIds($elections) : [];
        $membersQuery->withExists([
            'participations as has_submitted_ballot' => fn (Builder $query) => $query->where('status', 'submitted'),
            'electorEntries as has_final_entry' => fn (Builder $query) => $query->whereIn('election_id', $finalElectionIds),
            'electorEntries as has_email_locked_entry' => fn (Builder $query) => $query->whereIn('election_id', $emailLockedElectionIds),
            'participations as has_email_locked_participation' => fn (Builder $query) => $query->whereIn('election_id', $emailLockedElectionIds),
        ]);
        $membersQuery->with([
            'electorEntries' => fn (HasMany $query) => $election
                ? $query->where('election_id', $election->getKey())
                : $query->whereRaw('1 = 0'),
            'participations' => fn (HasMany $query) => $election
                ? $query->where('election_id', $election->getKey())
                : $query->whereRaw('1 = 0'),
        ]);

        $members = $membersQuery
            ->orderBy('first_name')
            ->orderBy('last_name')
            ->paginate((int) ($filters['perPage'] ?? 10))
            ->withQueryString()
            ->through(function (User $user) use ($superAdmin): array {
                return [
                    'id' => $user->getKey(),
                    'canDelete' => $superAdmin && ! $user->has_submitted_ballot && ! $user->has_final_entry,
                    'canEditEmail' => $superAdmin && ! $user->has_email_locked_entry && ! $user->has_email_locked_participation,
                    'deleteBlockReason' => $user->has_submitted_ballot
                        ? self::SUBMITTED_BALLOT_BLOCK
                        : ($user->has_final_entry ? self::FINAL_ELECTION_BLOCK : null),
                    'firstName' => $user->first_name,
                    'lastName' => $user->last_name,
                    'email' => $user->email,
                    'memberId' => $user->member_id,
                    'specialty' => $user->specialty,
                    'memberType' => $user->member_type,
                    'memberTypeLabel' => $user->memberTypeLabel(),
                    'emailPending' => VoterRegisterImportService::isPlaceholderEmail($user->email),
                    'eligible' => (bool) $user->electorEntries->first()?->eligible,
                    'votingStatus' => $user->participations->contains(
                        fn ($participation): bool => $participation->status === 'submitted' && $participation->submitted_at !== null,
                    ) ? 'voted' : 'not_voted',
                ];
            });

        $total = User::query()->where('role', 'voter')->count();
        $eligible = $election
            ? User::query()->where('role', 'voter')->whereHas('electorEntries', fn (Builder $query) => $query
                ->where('election_id', $election->getKey())
                ->where('eligible', true))->count()
            : 0;
        $voted = $election
            ? User::query()->where('role', 'voter')->whereHas('participations', fn (Builder $query) => $query
                ->where('election_id', $election->getKey())
                ->where('status', 'submitted')
                ->whereNotNull('submitted_at'))->count()
            : 0;

        return Inertia::render('admin/Members', [
            'admin' => Auth::guard('admin')->user(),
            'members' => $members,
            'canManageIdentity' => $superAdmin,
            'memberMessage' => $request->session()->get('member_message'),
            'metrics' => [
                'enrolled' => $total,
                'eligible' => $eligible,
                'ineligible' => max(0, $total - $eligible),
                'voted' => $voted,
            ],
            'filters' => [
                'q' => $filters['q'] ?? '',
                'eligibility' => $filters['eligibility'] ?? 'all',
                'voting' => $filters['voting'] ?? 'all',
                'category' => $category,
                'perPage' => (int) ($filters['perPage'] ?? 10),
            ],
            'importPreview' => $request->session()->get('members_import_preview'),
            'importResult' => $request->session()->get('members_import_result'),
            'electionOpen' => $election !== null
                && $election->opens_at !== null
                && ! $election->opens_at->isFuture(),
        ]);
    }

    /**
     * Add one voter. The member ID is generated in the same sequence the voter
     * register import uses, and the member goes through password setup on first sign-in.
     */
    public function store(Request $request, VoterRegisterImportService $register): RedirectResponse
    {
        $this->authorizeMemberManagement();
        if (is_string($request->input('email'))) {
            $request->merge(['email' => Str::lower(trim($request->input('email')))]);
        }

        $validated = $request->validate([
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email:rfc', 'max:255'],
            'member_type' => ['required', Rule::in(array_keys(User::MEMBER_TYPES))],
            'eligible' => ['required', 'boolean'],
        ]);

        $user = DB::transaction(function () use ($validated, $register): User {
            $election = Election::query()->where('year', 2026)->lockForUpdate()->first();
            if (! $election || ($election->opens_at !== null && ! $election->opens_at->isFuture())) {
                throw ValidationException::withMessages([
                    'eligible' => 'Members cannot be added to the register after the poll opens.',
                ]);
            }

            if (User::query()->whereRaw('LOWER(email) = ?', [$validated['email']])->lockForUpdate()->exists()) {
                throw ValidationException::withMessages([
                    'email' => 'This email is already registered to another user.',
                ]);
            }

            $user = new User;
            $user->forceFill([
                'first_name' => $validated['first_name'],
                'last_name' => $validated['last_name'],
                'email' => $validated['email'],
                'member_id' => self::NEW_MEMBER_ID_PREFIX.str_pad((string) $register->nextMemberNumber(self::NEW_MEMBER_ID_PREFIX), 3, '0', STR_PAD_LEFT),
                'role' => 'voter',
                'member_type' => $validated['member_type'],
                'password' => Str::password(48),
                'must_change_password' => true,
            ])->save();

            ElectorEntry::query()->create([
                'id' => (string) Str::uuid(),
                'election_id' => $election->getKey(),
                'user_id' => $user->getKey(),
                'member_id' => $user->member_id,
                'eligible' => (bool) $validated['eligible'],
            ]);

            $this->auditIdentityChange($user, 'member.created', [
                'member_type' => $validated['member_type'],
                'eligible' => (bool) $validated['eligible'],
            ]);

            return $user;
        });

        return back()->with('member_message', "Dr. {$user->first_name} {$user->last_name} was added with member ID {$user->member_id}.");
    }

    public function previewImport(Request $request, MemberImportService $importer): RedirectResponse
    {
        $this->authorizeMemberManagement();
        $validated = $request->validate([
            'file' => ['required', 'file', 'max:10240', 'extensions:xls,xlsx,csv'],
        ]);

        $preview = $importer->preview($validated['file']);
        $request->session()->put('members_import_preview', [
            ...$preview,
            'token' => (string) Str::uuid(),
        ]);

        return to_route('admin.members');
    }

    public function confirmImport(Request $request): RedirectResponse
    {
        $this->authorizeMemberManagement();
        $validated = $request->validate([
            'token' => ['required', 'uuid'],
        ]);
        $preview = $request->session()->get('members_import_preview');

        if (! is_array($preview)
            || ! hash_equals((string) ($preview['token'] ?? ''), $validated['token'])
            || ($preview['errors'] ?? []) !== []
            || ($preview['rows'] ?? []) === []) {
            throw ValidationException::withMessages([
                'token' => 'This import preview is no longer valid. Upload the spreadsheet again.',
            ]);
        }

        $result = DB::transaction(function () use ($preview): array {
            $created = 0;
            $updated = 0;

            foreach ($preview['rows'] as $row) {
                $emailMatch = User::query()
                    ->whereRaw('LOWER(email) = ?', [Str::lower($row['email'])])
                    ->lockForUpdate()
                    ->first();
                $memberMatch = User::query()
                    ->whereRaw('LOWER(member_id) = ?', [Str::lower($row['member_id'])])
                    ->lockForUpdate()
                    ->first();

                if (($emailMatch && $emailMatch->role !== 'voter')
                    || ($memberMatch && $memberMatch->role !== 'voter')
                    || ($emailMatch && $memberMatch && $emailMatch->isNot($memberMatch))
                    || ($emailMatch && $emailMatch->member_id && Str::lower($emailMatch->member_id) !== Str::lower($row['member_id']))
                    || ($memberMatch && Str::lower($memberMatch->email) !== Str::lower($row['email']))) {
                    throw ValidationException::withMessages([
                        'file' => "The import now conflicts with an existing account at spreadsheet row {$row['rowNumber']}.",
                    ]);
                }

                $existing = $emailMatch ?? $memberMatch;
                if ($existing) {
                    $existing->forceFill([
                        'first_name' => $row['first_name'],
                        'last_name' => $row['last_name'],
                        'specialty' => $row['specialty'],
                    ])->save();
                    $updated++;

                    continue;
                }

                User::query()->create([
                    'first_name' => $row['first_name'],
                    'last_name' => $row['last_name'],
                    'email' => $row['email'],
                    'member_id' => $row['member_id'],
                    'specialty' => $row['specialty'],
                    'role' => 'voter',
                    'password' => Str::password(48),
                    'must_change_password' => true,
                ]);
                $created++;
            }

            return ['created' => $created, 'updated' => $updated];
        });

        $request->session()->forget('members_import_preview');

        return to_route('admin.members')->with('members_import_result', $result);
    }

    public function cancelImport(Request $request): RedirectResponse
    {
        $this->authorizeMemberManagement();
        $request->session()->forget('members_import_preview');

        return to_route('admin.members');
    }

    public function downloadList(): StreamedResponse
    {
        $this->authorizeMemberManagement();

        return response()->streamDownload(static function (): void {
            $output = fopen('php://output', 'w');
            if ($output === false) {
                throw new \RuntimeException('Unable to create the member list export.');
            }

            fputcsv($output, ['first_name', 'last_name', 'email', 'member_id', 'specialty']);

            foreach (User::query()
                ->where('role', 'voter')
                ->orderBy('first_name')
                ->orderBy('last_name')
                ->cursor() as $user) {
                fputcsv($output, [
                    $user->first_name,
                    $user->last_name,
                    $user->email,
                    $user->member_id,
                    $user->specialty,
                ]);
            }

            fclose($output);
        }, 'ard-uuth-members.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function setEligibility(Request $request): RedirectResponse
    {
        $this->authorizeMemberManagement();
        $validated = $request->validate([
            'user_ids' => ['required', 'array', 'min:1', 'max:1000'],
            'user_ids.*' => ['required', 'integer', 'distinct'],
            'eligible' => ['required', 'boolean'],
        ]);

        $election = Election::query()->where('year', 2026)->first();
        if (! $election || ($election->opens_at !== null && ! $election->opens_at->isFuture())) {
            throw ValidationException::withMessages([
                'eligible' => 'Voter eligibility cannot be changed after the poll opens.',
            ]);
        }

        $users = User::query()
            ->where('role', 'voter')
            ->whereIn('id', $validated['user_ids'])
            ->get();
        if ($users->count() !== count($validated['user_ids']) || $users->contains(fn (User $user): bool => ! $user->member_id)) {
            throw ValidationException::withMessages([
                'user_ids' => 'Select existing members with a member ID.',
            ]);
        }

        DB::transaction(function () use ($users, $election, $validated): void {
            foreach ($users as $user) {
                $entry = ElectorEntry::query()->firstOrNew([
                    'election_id' => $election->getKey(),
                    'user_id' => $user->getKey(),
                ]);
                if (! $entry->exists) {
                    $entry->id = (string) Str::uuid();
                }
                $entry->member_id = $user->member_id;
                $entry->eligible = (bool) $validated['eligible'];
                $entry->save();
            }
        });

        return back()->with('members_eligibility_updated', count($users));
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $this->authorizeMemberManagement();
        abort_unless($user->role === 'voter', 404);
        $superAdmin = Auth::guard('admin')->user()->isSuperAdmin();
        if ($request->has('email')) {
            abort_unless($superAdmin, 403);
            if (is_string($request->input('email'))) {
                $request->merge(['email' => Str::lower(trim($request->input('email')))]);
            }
        }

        $validated = $request->validate([
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'specialty' => ['nullable', 'string', 'max:255'],
            'email' => ['sometimes', 'required', 'email:rfc', 'max:255'],
        ]);

        DB::transaction(function () use ($user, $validated): void {
            $elections = Election::query()->orderBy('id')->lockForUpdate()->get();
            $locked = User::query()->whereKey($user->getKey())->where('role', 'voter')->lockForUpdate()->firstOrFail();
            $newEmail = $validated['email'] ?? $locked->email;
            if ($newEmail !== $locked->email) {
                $emailLockedIds = $this->emailLockedElectionIds($elections);
                if ($locked->electorEntries()->whereIn('election_id', $emailLockedIds)->exists()
                    || $locked->participations()->whereIn('election_id', $emailLockedIds)->exists()) {
                    throw ValidationException::withMessages(['email' => 'Email cannot be changed during an active or suspended election.']);
                }
                if (User::query()->whereRaw('LOWER(email) = ?', [$newEmail])->where('id', '!=', $locked->id)->exists()) {
                    throw ValidationException::withMessages(['email' => 'This email is already registered to another user.']);
                }
                $this->clearMemberCredentials($locked, [$locked->email, $newEmail]);
                $locked->forceFill([
                    'email_verified_at' => null,
                    'password' => Str::password(48),
                    'password_changed_at' => null,
                    'must_change_password' => true,
                    'temporary_password_expires_at' => null,
                    'remember_token' => null,
                    'recognition_cookie_hash' => null,
                ]);
                $this->auditIdentityChange($locked, 'member.email_updated', [
                    'previous_email_hash' => hash('sha256', Str::lower($locked->email)),
                    'new_email_hash' => hash('sha256', $newEmail),
                ]);
            }
            $locked->forceFill($validated)->save();
        });

        return back()->with('member_message', 'Member details updated. If the email changed, the member must complete password setup again.');
    }

    public function destroy(User $user): RedirectResponse
    {
        abort_unless(Auth::guard('admin')->user()?->isSuperAdmin(), 403);
        abort_unless($user->role === 'voter', 404);

        DB::transaction(function () use ($user): void {
            $elections = Election::query()->orderBy('id')->lockForUpdate()->get();
            $locked = User::query()->whereKey($user->getKey())->where('role', 'voter')->lockForUpdate()->firstOrFail();
            $this->assertDeletable($locked, $elections);
            $clearedParticipations = $locked->participations()->count();
            $wasRegistered = $locked->electorEntries()->exists();
            $this->clearMemberCredentials($locked, [$locked->email]);
            DB::table('sessions')->where('user_id', $locked->getKey())->delete();
            $locked->participations()->delete();
            $locked->electorEntries()->delete();
            $this->auditIdentityChange($locked, 'member.deleted', [
                'cleared_unsubmitted_participations' => $clearedParticipations,
                'removed_from_register' => $wasRegistered,
            ]);
            $locked->delete();
        });

        return back()->with('member_message', 'Member record deleted.');
    }

    /**
     * Elections whose register is final: closed, or with published or stored results.
     *
     * @return list<string>
     */
    private function finalElectionIds($elections): array
    {
        return $elections->filter(fn (Election $election): bool => $election->pollStatus() === 'closed'
            || $election->published_at !== null
            || DB::table('result_snapshots')->where('election_id', $election->id)->exists()
        )->modelKeys();
    }

    /**
     * A super admin may delete any member who has not cast a ballot; unsubmitted
     * voting records are cleared with the account. A cast ballot is anonymous and
     * cannot be removed, so deleting its voter would leave a ballot without a
     * voter and let the person be added again and vote twice.
     */
    private function assertDeletable(User $user, $elections): void
    {
        if ($user->participations()->where('status', 'submitted')->exists()) {
            throw ValidationException::withMessages(['member' => self::SUBMITTED_BALLOT_BLOCK]);
        }

        if ($user->electorEntries()->whereIn('election_id', $this->finalElectionIds($elections))->exists()) {
            throw ValidationException::withMessages(['member' => self::FINAL_ELECTION_BLOCK]);
        }
    }

    private function emailLockedElectionIds($elections): array
    {
        // Email corrections do not change member IDs, register entries or historical ballots.
        // Nevertheless, do not transfer account access while an election can be underway.
        return $elections->filter(fn (Election $election): bool => $election->suspended
            || $election->pollStatus() === 'open'
            || ($election->lifecycle === 'open' && $election->pollStatus() !== 'closed'
                && ($election->opens_at === null || ! $election->opens_at->isFuture()))
        )->modelKeys();
    }

    private function clearMemberCredentials(User $user, array $emails): void
    {
        $emails = array_map(fn (string $email) => Str::lower($email), $emails);
        DB::table('password_reset_tokens')->whereIn(DB::raw('LOWER(email)'), $emails)->delete();
        DB::table('test_user_temp_table')->whereIn(DB::raw('LOWER(email)'), $emails)->delete();
        if (config('session.driver') === 'database') {
            DB::connection(config('session.connection'))->table(config('session.table'))
                ->where('user_id', $user->id)->delete();
        }
    }

    private function auditIdentityChange(User $user, string $action, array $context = []): void
    {
        AuditEvent::query()->create([
            'id' => (string) Str::uuid(),
            'admin_id' => Auth::guard('admin')->id(),
            'action' => $action,
            'context' => ['member_user_id' => $user->id, ...$context],
            'created_at' => now(),
        ]);
    }

    private function authorizeMemberManagement(): void
    {
        $admin = Auth::guard('admin')->user();
        abort_unless($admin instanceof Admin && in_array($admin->role, ['super_admin', 'election_admin'], true), 403);
    }
}
