<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\Election;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ElectionSettingsController extends Controller
{
    public function show(): Response
    {
        $this->authorizeElectionSettings();

        $election = Election::query()->where('year', 2026)->first();
        $positions = $election
            ? $election->positions()->withCount([
                'candidates',
                'candidates as approved_candidates_count' => fn (Builder $query) => $query->where('verified', true),
            ])->get()
            : collect();
        $eligibleVoters = $election
            ? User::query()->where('role', 'voter')->whereHas('electorEntries', fn (Builder $query) => $query
                ->where('election_id', $election->getKey())
                ->where('eligible', true))->count()
            : 0;
        $approvedCandidates = $positions->sum('approved_candidates_count');
        $totalCandidates = $positions->sum('candidates_count');
        $hasSubmittedBallots = $election?->participations()
            ->where('status', 'submitted')
            ->whereNotNull('submitted_at')
            ->count() ?? 0;
        $timezone = $election?->timezone ?? 'Africa/Lagos';
        $openAt = $election?->opens_at?->setTimezone($timezone);
        $closeAt = $election?->closes_at?->setTimezone($timezone);
        $canEdit = true;
        $canReset = $election !== null;

        return Inertia::render('admin/Section', [
            'section' => 'election-settings',
            'title' => 'Election settings',
            'admin' => Auth::guard('admin')->user(),
            'rows' => [],
            'electionSettings' => [
                'configured' => $election !== null,
                'title' => $election?->title ?? 'ARD-UUTH Election 2026',
                'timezone' => $timezone,
                'openDate' => $openAt?->format('Y-m-d') ?? '',
                'openTime' => $openAt?->format('H:i') ?? '',
                'closeDate' => $closeAt?->format('Y-m-d') ?? '',
                'closeTime' => $closeAt?->format('H:i') ?? '',
                'status' => $election?->pollStatus() ?? 'draft',
                'showCountdown' => $election?->show_countdown ?? true,
                'eligibleVoters' => $eligibleVoters,
                'positions' => $positions->count(),
                'approvedCandidates' => $approvedCandidates,
                'pendingCandidates' => max(0, $totalCandidates - $approvedCandidates),
                'submittedBallots' => $hasSubmittedBallots,
                'canEdit' => $canEdit,
                'canReset' => $canReset,
                'serverNow' => now()->toIso8601String(),
                'emailVerificationConfigured' => config('mail.default') !== 'log',
                'passwordChangeRequired' => ! (config('election.allow_unchanged_password_ballots') && ! app()->isProduction()),
            ],
        ]);
    }

    public function saveDraft(Request $request): RedirectResponse
    {
        $this->authorizeElectionSettings();
        $settings = $this->validatedSettings($request);

        $this->persistSettings($settings, 'draft');

        return back()->with('election_settings_saved', 'Election draft saved.');
    }

    public function schedule(Request $request): RedirectResponse
    {
        $this->authorizeElectionSettings();
        $settings = $this->validatedSettings($request);

        $this->persistSettings($settings, 'open');

        return back()->with('election_settings_saved', 'Poll schedule saved.');
    }

    public function resetSchedule(): RedirectResponse
    {
        $this->authorizeElectionSettings();

        DB::transaction(function (): void {
            $election = Election::query()
                ->where('year', 2026)
                ->lockForUpdate()
                ->firstOrFail();

            $election->forceFill([
                'opens_at' => null,
                'closes_at' => null,
                'lifecycle' => 'draft',
                'suspended' => false,
            ])->save();
        });

        return back()->with('election_settings_saved', 'Saved poll schedule cleared. Update the dates and times before scheduling again.');
    }

    /**
     * @return array{
     *     title: string,
     *     timezone: string,
     *     open_date: string,
     *     open_time: string,
     *     close_date: string,
     *     close_time: string,
     *     show_countdown: bool,
     *     opens_at: CarbonImmutable,
     *     closes_at: CarbonImmutable
     * }
     */
    private function validatedSettings(Request $request): array
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'timezone' => ['required', 'timezone'],
            'open_date' => ['required', 'date_format:Y-m-d'],
            'open_time' => ['required', 'date_format:H:i'],
            'close_date' => ['required', 'date_format:Y-m-d'],
            'close_time' => ['required', 'date_format:H:i'],
            'show_countdown' => ['required', 'boolean'],
        ]);

        $opensAt = CarbonImmutable::parse($validated['open_date'].' '.$validated['open_time'], $validated['timezone']);
        $closesAt = CarbonImmutable::parse($validated['close_date'].' '.$validated['close_time'], $validated['timezone']);

        if (! $opensAt->isFuture()) {
            throw ValidationException::withMessages([
                'open_date' => 'The poll opening time must be in the future.',
            ]);
        }

        if (! $closesAt->greaterThan($opensAt)) {
            throw ValidationException::withMessages([
                'close_time' => 'The poll closing time must be after its opening time.',
            ]);
        }

        return [
            ...$validated,
            'show_countdown' => (bool) $validated['show_countdown'],
            'opens_at' => $opensAt->utc(),
            'closes_at' => $closesAt->utc(),
        ];
    }

    /**
     * @param  array{
     *     title: string,
     *     timezone: string,
     *     opens_at: CarbonImmutable,
     *     closes_at: CarbonImmutable,
     *     show_countdown: bool
     * }  $settings
     */
    private function persistSettings(array $settings, string $lifecycle): void
    {
        DB::transaction(function () use ($settings, $lifecycle): void {
            $election = Election::query()
                ->where('year', 2026)
                ->lockForUpdate()
                ->first();

            if (! $election) {
                $election = new Election;
                $election->forceFill([
                    'id' => (string) Str::uuid(),
                    'year' => 2026,
                    'ballot_version' => '2026-v1',
                    'suspended' => false,
                ]);
            }

            $election->forceFill([
                'title' => $settings['title'],
                'timezone' => $settings['timezone'],
                'opens_at' => $settings['opens_at'],
                'closes_at' => $settings['closes_at'],
                'show_countdown' => $settings['show_countdown'],
                'lifecycle' => $lifecycle,
            ])->save();
        });
    }

    private function authorizeElectionSettings(): void
    {
        $admin = Auth::guard('admin')->user();
        abort_unless($admin instanceof Admin && $admin->isSuperAdmin(), 403);
    }
}
