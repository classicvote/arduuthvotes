<?php

namespace App\Http\Controllers;

use App\Models\Election;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class SubmitBallotController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'choices' => ['required', 'array'],
            'choices.*' => ['nullable', 'uuid'],
        ]);

        $user = $request->user();
        $passwordChangeBypassEnabled = config('election.allow_unchanged_password_ballots') && ! app()->isProduction();

        if (
            ! $user
            || $user->role !== 'voter'
            || (! $passwordChangeBypassEnabled && ($user->must_change_password || $user->password_changed_at === null))
        ) {
            abort(403, 'Only eligible voters who have changed their password can submit a ballot.');
        }

        $election = Election::query()->where('year', 2026)->firstOrFail();
        if (
            $election->suspended
            || $election->lifecycle !== 'open'
            || $election->opens_at === null
            || $election->closes_at === null
            || $election->opens_at->isFuture()
            || ! $election->closes_at->isFuture()
        ) {
            abort(403, 'Voting is not currently open.');
        }

        $positions = $election->positions()
            ->with(['candidates' => fn (HasMany $query) => $query
                ->where('verified', true)
                ->select(['id', 'position_id'])])
            ->get();
        $choices = $validated['choices'];
        $positionIds = $positions->modelKeys();
        if (count($choices) !== count($positionIds) || array_diff(array_keys($choices), $positionIds) !== []) {
            throw ValidationException::withMessages([
                'choices' => 'Choose or abstain for every ballot position before submitting.',
            ]);
        }

        $validatedChoices = [];
        foreach ($positions as $position) {
            if (! array_key_exists($position->id, $choices)) {
                throw ValidationException::withMessages([
                    'choices' => 'Choose or abstain for every ballot position before submitting.',
                ]);
            }

            $candidateId = $choices[$position->id];
            if ($candidateId !== null && ! $position->candidates->contains('id', $candidateId)) {
                throw ValidationException::withMessages([
                    "choices.{$position->id}" => 'Select a candidate running for this position.',
                ]);
            }

            $validatedChoices[$position->id] = $candidateId;
        }

        $ciphertext = Crypt::encryptString(json_encode($validatedChoices, JSON_THROW_ON_ERROR));
        DB::transaction(function () use ($election, $user, $ciphertext): void {
            $lockedElection = Election::query()
                ->whereKey($election->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if (
                $lockedElection->suspended
                || $lockedElection->lifecycle !== 'open'
                || $lockedElection->opens_at === null
                || $lockedElection->closes_at === null
                || $lockedElection->opens_at->isFuture()
                || ! $lockedElection->closes_at->isFuture()
            ) {
                abort(403, 'Voting is not currently open.');
            }

            $submittedAt = now();
            $participationInserted = DB::table('participations')->insertOrIgnore([
                'id' => (string) Str::uuid(),
                'election_id' => $lockedElection->id,
                'user_id' => $user->id,
                'acknowledgement' => (string) Str::uuid(),
                'status' => 'submitted',
                'submitted_at' => $submittedAt,
                'created_at' => $submittedAt,
                'updated_at' => $submittedAt,
            ]);

            if ($participationInserted !== 1) {
                throw ValidationException::withMessages([
                    'ballot' => 'A ballot has already been submitted for this election.',
                ]);
            }

            $lockedElection->ballotEnvelopes()->create([
                'id' => (string) Str::uuid(),
                'ballot_version' => $lockedElection->ballot_version,
                'ciphertext' => $ciphertext,
                'key_version' => 1,
                'created_at' => $submittedAt,
            ]);
        });

        Inertia::clearHistory();

        return redirect()->route('ballot.success')->with('ballot_success_user_id', $user->getKey());
    }
}
