<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\AuditEvent;
use App\Models\Election;
use App\Models\ElectorEntry;
use App\Models\User;
use App\Services\MemberImportService;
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
    public function index(Request $request): Response
    {
        $this->authorizeMemberManagement();

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'eligibility' => ['nullable', Rule::in(['all', 'eligible', 'ineligible'])],
            'voting' => ['nullable', Rule::in(['all', 'voted', 'not_voted'])],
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
            ->through(function (User $user): array {
                return [
                    'id' => $user->getKey(),
                    'firstName' => $user->first_name,
                    'lastName' => $user->last_name,
                    'email' => $user->email,
                    'memberId' => $user->member_id,
                    'specialty' => $user->specialty,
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
                'perPage' => (int) ($filters['perPage'] ?? 10),
            ],
            'importPreview' => $request->session()->get('members_import_preview'),
            'importResult' => $request->session()->get('members_import_result'),
            'electionOpen' => $election !== null
                && $election->opens_at !== null
                && ! $election->opens_at->isFuture(),
        ]);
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

        $validated = $request->validate([
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'specialty' => ['nullable', 'string', 'max:255'],
        ]);

        $user->forceFill($validated)->save();

        return back()->with('member_updated', true);
    }

    /**
     * Members who have voted are kept; the register is locked once the poll opens.
     */
    public function destroy(User $user): RedirectResponse
    {
        $this->authorizeMemberManagement();
        abort_unless($user->role === 'voter', 404);

        $election = Election::query()->where('year', 2026)->first();
        if ($election && $election->opens_at !== null && ! $election->opens_at->isFuture()) {
            throw ValidationException::withMessages([
                'member' => 'Members cannot be deleted after the poll opens.',
            ]);
        }

        if ($user->participations()->where('status', 'submitted')->exists()) {
            throw ValidationException::withMessages([
                'member' => 'This member has submitted a ballot and cannot be deleted.',
            ]);
        }

        DB::transaction(function () use ($user): void {
            AuditEvent::query()
                ->where('actor_id', $user->getKey())
                ->get()
                ->each(fn (AuditEvent $event) => $event->forceFill([
                    'context' => [
                        ...($event->context ?? []),
                        'actorName' => $user->fullName(),
                        'actorType' => 'User',
                    ],
                ])->save());

            $user->participations()->delete();
            $user->electorEntries()->delete();
            $user->delete();
        });

        return back()->with('member_deleted', true);
    }

    private function authorizeMemberManagement(): void
    {
        $admin = Auth::guard('admin')->user();
        abort_unless($admin instanceof Admin && in_array($admin->role, ['super_admin', 'election_admin'], true), 403);
    }
}
