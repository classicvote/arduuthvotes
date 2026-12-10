<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\AuditEvent;
use App\Models\Election;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function overview(): Response
    {
        $election = Election::query()->where('year', 2026)->first();
        $admin = Auth::guard('admin')->user();

        if (Gate::forUser($admin)->allows('view-live-standings')) {
            return Inertia::render('admin/SuperAdminOverview', [
                'admin' => $admin,
                'electionHeading' => $election ? 'Election '.$election->year : null,
                'refreshIntervalSeconds' => $election?->refreshIntervalSeconds() ?? (int) config('election.default_refresh_interval_seconds'),
            ]);
        }

        $eligibleVoters = User::query()->where('role', 'voter');
        if ($election) {
            $eligibleVoters->whereHas('electorEntries', fn (Builder $query) => $query
                ->where('election_id', $election->getKey())
                ->where('eligible', true));
        } else {
            $eligibleVoters->whereRaw('1 = 0');
        }

        $submittedParticipation = static function (Builder $query) use ($election): void {
            $query->where('status', 'submitted')
                ->whereNotNull('submitted_at');

            if ($election) {
                $query->where('election_id', $election->getKey());
            } else {
                $query->whereRaw('1 = 0');
            }
        };

        $eligible = (clone $eligibleVoters)->count();
        $voted = (clone $eligibleVoters)->whereHas('participations', $submittedParticipation)->count();
        $turnout = $eligible > 0 ? (int) round(($voted / $eligible) * 100) : 0;

        return Inertia::render('admin/Overview', [
            'admin' => Auth::guard('admin')->user(),
            'memberCount' => User::count(),
            'participation' => [
                'eligible' => $eligible,
                'voted' => $voted,
                'turnout' => $turnout,
            ],
            'serverNow' => now()->toIso8601String(),
            'election' => $election ? [
                'title' => $election->title,
                'lifecycle' => $election->lifecycle,
                'status' => $election->pollStatus(),
                'opensAt' => $election->opens_at?->toIso8601String(),
                'closesAt' => $election->closes_at?->toIso8601String(),
                'published' => (bool) $election->published_at,
                'showCountdown' => $election->show_countdown,
            ] : null,
        ]);
    }

    public function page(string $section)
    {
        $election = Election::query()->where('year', 2026)->first();
        $titles = [
            'members' => 'Members',
            'positions' => 'Positions',
            'candidates' => 'Candidates',
            'election-settings' => 'Election settings',
            'participation' => 'Participation',
            'results' => 'Results & reports',
            // 'voter-support' => 'Voter support',
            'admin-access' => 'Admin access',
            'settings-audit' => 'Settings & audit',
        ];

        $data = [
            'positions' => $election
                ? $election->positions()->withCount([
                    'candidates',
                    'candidates as approved_candidates_count' => fn ($query) => $query->where('verified', true),
                ])->get(['id', 'name', 'display_order', 'included', 'voting_scope'])
                : [],
            'admins' => $this->canManageAdmins()
                ? Admin::query()->where('role', '!=', 'super_admin')->orderBy('name')->get(['id', 'name', 'username', 'email', 'role', 'status', 'two_factor_confirmed_at'])
                : [],
        ];
        $auditEvents = $section === 'settings-audit'
            ? AuditEvent::query()
                ->with([
                    'admin:id,name,role',
                    'actor:id,first_name,last_name,role',
                ])
                ->where(function (Builder $query): void {
                    $query->whereHas('admin', fn (Builder $adminQuery) => $adminQuery
                        ->where('role', '!=', 'super_admin'))
                        ->orWhereHas('actor', fn (Builder $userQuery) => $userQuery
                            ->where('role', 'voter'))
                        ->orWhere(fn (Builder $removedActorQuery) => $removedActorQuery
                            ->whereNull('admin_id')
                            ->whereNull('actor_id')
                            ->whereNotNull('context->actorName'));
                })
                ->orderByDesc('created_at')
                ->limit(50)
                ->get()
                ->map(fn (AuditEvent $event): array => [
                    'id' => $event->getKey(),
                    'timestamp' => $event->created_at?->toIso8601String(),
                    'actor' => $event->admin?->name ?? $event->actor?->fullName() ?? $event->context['actorName'] ?? 'Former user',
                    'actorType' => $event->admin || ($event->actor === null && ($event->context['actorType'] ?? null) === 'Admin') ? 'Admin' : 'User',
                    'action' => $event->action,
                    'record' => $event->context['record'] ?? 'Admin portal',
                    'outcome' => $event->context['outcome'] ?? 'Success',
                    'details' => $event->context['details'] ?? 'Administrative action',
                ])->all()
            : [];

        $rowKey = match ($section) {
            'admin-access' => 'admins',
            default => $section,
        };

        return Inertia::render('admin/Section', [
            'section' => $section,
            'title' => $titles[$section] ?? 'Administration',
            'admin' => Auth::guard('admin')->user(),
            'rows' => $data[$rowKey] ?? [],
            'auditEvents' => $auditEvents,
            'election' => $election ? [
                'title' => $election->title,
                'lifecycle' => $election->lifecycle,
                'status' => $election->pollStatus(),
                'opensAt' => $election->opens_at?->toIso8601String(),
                'closesAt' => $election->closes_at?->toIso8601String(),
                'publishedAt' => $election->published_at?->toIso8601String(),
                'showCountdown' => $election->show_countdown,
            ] : null,
            'serverNow' => now()->toIso8601String(),
            'positionsManagement' => $section === 'positions' ? [
                'canManage' => in_array(Auth::guard('admin')->user()?->role, ['super_admin', 'election_admin'], true),
                'locked' => $election?->ballotConfigurationIsLocked() ?? false,
            ] : null,
            'settingsAudit' => $section === 'settings-audit' ? [
                'associationName' => 'ARD-UUTH',
                'supportEmail' => 'info@arduuthvotes.org',
                'defaultRowsPerPage' => 10,
                'refreshIntervalSeconds' => $election?->refreshIntervalSeconds() ?? (int) config('election.default_refresh_interval_seconds'),
                'refreshIntervalOptions' => config('election.refresh_interval_options'),
                'canEditRefreshInterval' => $this->canManageAdmins() && $election !== null,
                'sessionLifetimeMinutes' => (int) config('session.lifetime'),
                'mfaRequired' => true,
                'auditLoggingConfigured' => true,
            ] : null,
        ]);
    }

    public function participation(Request $request): Response
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'voting' => ['nullable', Rule::in(['all', 'voted', 'not_voted'])],
            'perPage' => ['nullable', 'integer', Rule::in([5, 10, 25, 50])],
        ]);
        $election = Election::query()->where('year', 2026)->first();

        $eligibleVotersQuery = User::query()->where('role', 'voter');
        if ($election) {
            $eligibleVotersQuery->whereHas('electorEntries', fn (Builder $query) => $query
                ->where('election_id', $election->getKey())
                ->where('eligible', true));
        } else {
            $eligibleVotersQuery->whereRaw('1 = 0');
        }

        $submittedParticipation = static function (Builder $query) use ($election): void {
            $query->where('status', 'submitted')
                ->whereNotNull('submitted_at');

            if ($election) {
                $query->where('election_id', $election->getKey());
            } else {
                $query->whereRaw('1 = 0');
            }
        };

        $eligibleCount = (clone $eligibleVotersQuery)->count();
        $votedCount = (clone $eligibleVotersQuery)
            ->whereHas('participations', $submittedParticipation)
            ->count();

        $membersQuery = clone $eligibleVotersQuery;
        if ($search = mb_strtolower(trim($filters['q'] ?? ''))) {
            $membersQuery->where(function (Builder $query) use ($search): void {
                foreach (['first_name', 'last_name', 'email', 'member_id', 'specialty'] as $column) {
                    $query->orWhereRaw("LOWER({$column}) LIKE ?", ['%'.$search.'%']);
                }
            });
        }

        if (($filters['voting'] ?? 'all') === 'voted') {
            $membersQuery->whereHas('participations', $submittedParticipation);
        } elseif (($filters['voting'] ?? 'all') === 'not_voted') {
            $membersQuery->whereDoesntHave('participations', $submittedParticipation);
        }

        $participants = $membersQuery
            ->withCount(['participations as submitted_participations_count' => $submittedParticipation])
            ->orderBy('first_name')
            ->orderBy('last_name')
            ->paginate((int) ($filters['perPage'] ?? 10))
            ->withQueryString()
            ->through(fn (User $user): array => [
                'id' => $user->getKey(),
                'name' => $user->fullName(),
                'email' => $user->email,
                'specialty' => $user->specialty,
                'votingStatus' => $user->submitted_participations_count > 0 ? 'voted' : 'not_voted',
            ]);

        return Inertia::render('admin/Section', [
            'section' => 'participation',
            'title' => 'Participation',
            'admin' => Auth::guard('admin')->user(),
            'rows' => [],
            'participants' => $participants,
            'metrics' => [
                'eligible' => $eligibleCount,
                'voted' => $votedCount,
                'notVoted' => max(0, $eligibleCount - $votedCount),
                'turnout' => $eligibleCount > 0 ? (int) round($votedCount / $eligibleCount * 100) : 0,
            ],
            'filters' => [
                'q' => $filters['q'] ?? '',
                'voting' => $filters['voting'] ?? 'all',
                'perPage' => (int) ($filters['perPage'] ?? 10),
            ],
            'election' => $election ? [
                'title' => $election->title,
                'lifecycle' => $election->lifecycle,
                'opensAt' => $election->opens_at?->toIso8601String(),
                'closesAt' => $election->closes_at?->toIso8601String(),
                'timezone' => $election->timezone,
                'suspended' => (bool) $election->suspended,
            ] : null,
            'serverNow' => now()->toIso8601String(),
            'refreshIntervalSeconds' => $election?->refreshIntervalSeconds() ?? (int) config('election.default_refresh_interval_seconds'),
        ]);
    }

    private function canManageAdmins(): bool
    {
        return Auth::guard('admin')->user()?->role === 'super_admin';
    }
}
