<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\Candidate;
use App\Models\Election;
use App\Models\Position;
use App\Services\BallotDefinitionService;
use App\Support\CandidateMatcher;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

class CandidatesController extends Controller
{
    public function index(): Response
    {
        $election = Election::query()->where('year', 2026)->first();
        $positions = $election
            ? $election->positions()->with(['candidates' => fn (HasMany $query) => $query->orderBy('display_order')])->get()
            : collect();
        $candidates = $positions->flatMap(fn (Position $position) => $position->candidates->map(
            fn (Candidate $candidate): array => [
                'id' => $candidate->getKey(),
                'name' => $candidate->name,
                'specialty' => $candidate->specialty,
                'photoUrl' => $candidate->photo_url,
                'positionId' => $position->getKey(),
                'positionName' => $position->name,
                'positionOrder' => $position->display_order,
                'displayOrder' => $candidate->display_order,
                'verified' => $candidate->verified,
            ],
        ))->values();
        $ballotPreview = $positions->map(fn (Position $position): array => [
            'id' => $position->getKey(),
            'name' => $position->name,
            'included' => (bool) ($position->included ?? true),
            'method' => match (true) {
                $position->candidates->where('verified', true)->count() >= 2 => BallotDefinitionService::METHOD_CANDIDATE,
                $position->candidates->where('verified', true)->count() === 1 => BallotDefinitionService::METHOD_APPROVAL,
                default => 'unresolved',
            },
            'candidates' => $position->candidates
                ->where('verified', true)
                ->map(fn (Candidate $candidate): array => [
                    'id' => $candidate->getKey(),
                    'name' => $candidate->name,
                    'specialty' => $candidate->specialty,
                    'photoUrl' => $candidate->photo_url,
                ])->values(),
        ])->values();
        $approvedCandidates = $candidates->where('verified', true)->count();
        $candidateDetailsLocked = $election !== null && $this->candidateDetailsAreLocked($election);

        $presidentialSetupWarning = null;
        foreach ($positions as $position) {
            $setupCheck = CandidateMatcher::validatePresidentialSetup($position);
            if (! $setupCheck['is_valid']) {
                $presidentialSetupWarning = $setupCheck['warning'];
                break;
            }
        }

        return Inertia::render('admin/Section', [
            'section' => 'candidates',
            'title' => 'Candidates',
            'admin' => Auth::guard('admin')->user(),
            'rows' => [],
            'candidates' => $candidates,
            'candidatePositions' => $positions->map(fn (Position $position): array => [
                'id' => $position->getKey(),
                'name' => $position->name,
            ])->values(),
            'ballotPreview' => $ballotPreview,
            'candidateMetrics' => [
                'total' => $candidates->count(),
                'approved' => $approvedCandidates,
                'pending' => $candidates->count() - $approvedCandidates,
            ],
            'canManageCandidates' => $this->canManageCandidates(),
            'candidateDetailsLocked' => $candidateDetailsLocked,
            'presidentialSetupWarning' => $presidentialSetupWarning,
            'election' => $election ? [
                'title' => $election->title,
                'lifecycle' => $election->lifecycle,
                'status' => $election->pollStatus(),
                'opensAt' => $election->opens_at?->toIso8601String(),
                'closesAt' => $election->closes_at?->toIso8601String(),
                'suspended' => $election->suspended,
            ] : null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorizeCandidateManagement();
        $election = Election::query()->where('year', 2026)->firstOrFail();
        $validated = $this->validateCandidate($request, $election);

        DB::transaction(function () use ($validated): void {
            $election = $this->lockEditableElection();
            $position = Position::query()
                ->where('election_id', $election->getKey())
                ->lockForUpdate()
                ->findOrFail($validated['position_id']);
            $photoPath = $this->storePhoto($validated['photo'] ?? null);
            $displayOrder = (Candidate::query()->where('position_id', $position->getKey())->max('display_order') ?? 0) + 1;

            Candidate::query()->create([
                'id' => (string) Str::uuid(),
                'position_id' => $position->getKey(),
                'name' => $validated['name'],
                'specialty' => $validated['specialty'] ?? null,
                'display_order' => $displayOrder,
                'photo_path' => $photoPath,
                'verified' => false,
            ]);
        });

        return back()->with('candidate_saved', 'Candidate added and submitted for review.');
    }

    public function update(Request $request, Candidate $candidate): RedirectResponse
    {
        $this->authorizeCandidateManagement();
        $election = Election::query()->where('year', 2026)->firstOrFail();
        $this->ensureCandidateBelongsToElection($candidate, $election);
        $validated = $this->validateCandidateUpdate($request, $election);
        $oldPhotoPath = null;
        $newPhotoPath = null;

        DB::transaction(function () use ($candidate, $validated, &$oldPhotoPath, &$newPhotoPath): void {
            $election = $this->lockEditableElection();
            $lockedCandidate = Candidate::query()->lockForUpdate()->findOrFail($candidate->getKey());
            $this->ensureCandidateBelongsToElection($lockedCandidate, $election);
            $positionId = $validated['position_id'] ?? $lockedCandidate->position_id;
            $position = Position::query()
                ->where('election_id', $election->getKey())
                ->lockForUpdate()
                ->findOrFail($positionId);
            $oldPhotoPath = $lockedCandidate->photo_path;
            $newPhotoPath = $this->storePhoto($validated['photo'] ?? null);
            $displayOrder = $lockedCandidate->display_order;

            if ((string) $lockedCandidate->position_id !== (string) $position->getKey()) {
                $displayOrder = (Candidate::query()->where('position_id', $positionId)->max('display_order') ?? 0) + 1;
            }

            $lockedCandidate->forceFill([
                'position_id' => $position->getKey(),
                'name' => $validated['name'] ?? $lockedCandidate->name,
                'specialty' => array_key_exists('specialty', $validated)
                    ? $validated['specialty']
                    : $lockedCandidate->specialty,
                'display_order' => $displayOrder,
                'photo_path' => $newPhotoPath ?? $oldPhotoPath,
            ])->save();
        });

        if ($oldPhotoPath && $newPhotoPath && $oldPhotoPath !== $newPhotoPath) {
            $this->deletePhotoIfUnused($oldPhotoPath, (string) $candidate->getKey());
        }

        return back()->with('candidate_saved', 'Candidate profile updated.');
    }

    public function destroy(Candidate $candidate): RedirectResponse
    {
        $this->authorizeCandidateManagement();
        $election = Election::query()->where('year', 2026)->firstOrFail();
        $this->ensureCandidateBelongsToElection($candidate, $election);
        $photoPath = null;

        DB::transaction(function () use ($candidate, &$photoPath): void {
            $election = $this->lockEditableElection();
            $lockedCandidate = Candidate::query()->lockForUpdate()->findOrFail($candidate->getKey());
            $this->ensureCandidateBelongsToElection($lockedCandidate, $election);
            $photoPath = $lockedCandidate->photo_path;
            $lockedCandidate->delete();
        });

        if ($photoPath !== null) {
            $this->deletePhotoIfUnused($photoPath, (string) $candidate->getKey());
        }

        return back()->with('candidate_deleted', 'Candidate profile deleted.');
    }

    public function approve(Candidate $candidate): RedirectResponse
    {
        return $this->setCandidateApproval($candidate, true);
    }

    public function unapprove(Candidate $candidate): RedirectResponse
    {
        return $this->setCandidateApproval($candidate, false);
    }

    public function approveSelected(Request $request): RedirectResponse
    {
        return $this->setSelectedApproval($request, true);
    }

    public function unapproveSelected(Request $request): RedirectResponse
    {
        return $this->setSelectedApproval($request, false);
    }

    /**
     * @return array<string, mixed>
     */
    private function validateCandidate(Request $request, Election $election): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'specialty' => ['required', 'string', 'max:255'],
            'position_id' => [
                'required',
                'uuid',
                Rule::exists('positions', 'id')->where('election_id', $election->getKey()),
            ],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validateCandidateUpdate(Request $request, Election $election): array
    {
        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'specialty' => ['sometimes', 'required', 'string', 'max:255'],
            'position_id' => [
                'sometimes',
                'required',
                'uuid',
                Rule::exists('positions', 'id')->where('election_id', $election->getKey()),
            ],
            'photo' => ['sometimes', 'nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        if ($validated === []) {
            throw ValidationException::withMessages([
                'candidate' => 'Choose at least one candidate detail to update.',
            ]);
        }

        return $validated;
    }

    private function lockEditableElection(): Election
    {
        $election = Election::query()->where('year', 2026)->lockForUpdate()->firstOrFail();

        if ($this->candidateDetailsAreLocked($election)) {
            throw ValidationException::withMessages([
                'candidate' => 'Candidate changes are locked once voting opens or a ballot is submitted.',
            ]);
        }

        return $election;
    }

    private function setCandidateApproval(Candidate $candidate, bool $isApproved): RedirectResponse
    {
        $this->authorizeCandidateManagement();
        $election = Election::query()->where('year', 2026)->firstOrFail();
        $this->ensureCandidateBelongsToElection($candidate, $election);

        DB::transaction(function () use ($candidate, $isApproved): void {
            $election = $this->lockEditableElection();
            $lockedCandidate = Candidate::query()->lockForUpdate()->findOrFail($candidate->getKey());
            $this->ensureCandidateBelongsToElection($lockedCandidate, $election);
            $lockedCandidate->forceFill(['verified' => $isApproved])->save();
        });

        return back()->with(
            $isApproved ? 'candidate_approved' : 'candidate_unapproved',
            $isApproved ? 'Candidate approved for the ballot.' : 'Candidate removed from the ballot.',
        );
    }

    private function setSelectedApproval(Request $request, bool $isApproved): RedirectResponse
    {
        $this->authorizeCandidateManagement();
        $validated = $request->validate([
            'candidate_ids' => ['required', 'array', 'min:1'],
            'candidate_ids.*' => ['required', 'uuid', 'distinct'],
        ]);
        $updatedCount = 0;

        DB::transaction(function () use ($validated, $isApproved, &$updatedCount): void {
            $election = $this->lockEditableElection();
            $candidates = Candidate::query()
                ->whereIn('id', $validated['candidate_ids'])
                ->whereHas('position', fn (Builder $query) => $query->where('election_id', $election->getKey()))
                ->lockForUpdate()
                ->get();

            if ($candidates->count() !== count($validated['candidate_ids'])) {
                throw ValidationException::withMessages([
                    'candidate_ids' => 'Select candidates from this election only.',
                ]);
            }

            foreach ($candidates as $candidate) {
                if ((bool) $candidate->verified !== $isApproved) {
                    $candidate->forceFill(['verified' => $isApproved])->save();
                    $updatedCount++;
                }
            }
        });

        return back()->with(
            $isApproved ? 'candidate_approved' : 'candidate_unapproved',
            $updatedCount.' candidate(s) '.($isApproved ? 'approved for' : 'removed from').' the ballot.',
        );
    }

    private function candidateDetailsAreLocked(Election $election): bool
    {
        return $election->suspended
            || $election->lifecycle === 'closed'
            || ($election->opens_at !== null && ! $election->opens_at->isFuture())
            || ($election->closes_at !== null && ! $election->closes_at->isFuture())
            || $election->participations()
                ->where('status', 'submitted')
                ->whereNotNull('submitted_at')
                ->exists();
    }

    private function ensureCandidateBelongsToElection(Candidate $candidate, Election $election): void
    {
        abort_unless(
            $candidate->position()->where('election_id', $election->getKey())->exists(),
            404,
        );
    }

    private function storePhoto(?UploadedFile $photo): ?string
    {
        if ($photo === null) {
            return null;
        }

        $path = $photo->store('candidates', 'public');
        if (! is_string($path) || $path === '') {
            throw new RuntimeException('The candidate photo could not be stored.');
        }

        return $path;
    }

    private function deletePhotoIfUnused(string $path, string $candidateId): void
    {
        if (Candidate::query()->where('photo_path', $path)->where('id', '!=', $candidateId)->exists()) {
            return;
        }

        $disk = Storage::disk('public');
        if ($disk->exists($path) && ! $disk->delete($path)) {
            throw new RuntimeException('The previous candidate photo could not be removed.');
        }
    }

    private function canManageCandidates(): bool
    {
        $admin = Auth::guard('admin')->user();

        return $admin instanceof Admin && in_array($admin->role, ['super_admin', 'election_admin'], true);
    }

    private function authorizeCandidateManagement(): void
    {
        abort_unless($this->canManageCandidates(), 403);
    }
}
