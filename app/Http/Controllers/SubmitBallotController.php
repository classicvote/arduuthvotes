<?php

namespace App\Http\Controllers;

use App\Models\Election;
use App\Models\Participation;
use App\Models\User;
use App\Services\BallotDefinitionService;
use App\Services\BallotStyleService;
use App\Services\BallotValidationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class SubmitBallotController extends Controller
{
    private const ALLOWED_FIELDS = ['responses', 'ballot_version', 'submission_token'];

    public function __invoke(
        Request $request,
        BallotDefinitionService $definitions,
        BallotValidationService $validator,
        BallotStyleService $styles,
    ): RedirectResponse {
        $unexpectedFields = array_diff(array_keys($request->except(['_token', '_method'])), self::ALLOWED_FIELDS);
        if ($unexpectedFields !== []) {
            throw ValidationException::withMessages([
                'ballot' => 'Your ballot contained unexpected information and was not submitted.',
            ]);
        }

        $validated = $request->validate([
            'responses' => ['required', 'array'],
            'ballot_version' => ['required', 'string', 'size:64'],
            'submission_token' => ['required', 'uuid'],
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
        $acknowledgement = $this->acknowledgementFor($user, $validated['submission_token']);
        if ($this->alreadySubmittedWith($election, $user, $acknowledgement)) {
            return $this->successResponse($user);
        }

        if (! $election->isAcceptingBallots()) {
            abort(403, 'Voting is not currently open.');
        }

        $this->ensureVoterIsOnTheRegister($election, $user);

        $definition = $definitions->freezeForVoting($election);
        $style = $styles->styleForUser($user);
        $stylePositions = $styles->positionsForStyle($definition, $style);
        $payload = $validator->validate($definition, $stylePositions, $style, $validated['responses'], $validated['ballot_version']);
        $ciphertext = Crypt::encryptString(json_encode($payload, JSON_THROW_ON_ERROR));

        $committed = DB::transaction(function () use ($election, $user, $ciphertext, $acknowledgement, $definition): bool {
            $lockedElection = Election::query()
                ->whereKey($election->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if (! $lockedElection->isAcceptingBallots()) {
                abort(403, 'Voting is not currently open.');
            }

            $frozenFingerprint = $lockedElection->ballot_definition['fingerprint'] ?? null;
            if ($frozenFingerprint !== null && $frozenFingerprint !== $definition['fingerprint']) {
                throw ValidationException::withMessages([
                    'ballot' => 'This ballot has changed since you opened it. Return to the ballot to review the current positions.',
                ]);
            }

            $submittedAt = now();
            $participationInserted = DB::table('participations')->insertOrIgnore([
                'id' => (string) Str::uuid(),
                'election_id' => $lockedElection->id,
                'user_id' => $user->id,
                'acknowledgement' => $acknowledgement,
                'status' => 'submitted',
                'submitted_at' => $submittedAt,
                'created_at' => $submittedAt,
                'updated_at' => $submittedAt,
            ]);

            if ($participationInserted !== 1) {
                return false;
            }

            $lockedElection->ballotEnvelopes()->create([
                'id' => (string) Str::uuid(),
                'ballot_version' => $lockedElection->ballot_version,
                'ciphertext' => $ciphertext,
                'key_version' => 1,
                'created_at' => $submittedAt,
            ]);

            return true;
        });

        if (! $committed && ! $this->alreadySubmittedWith($election, $user, $acknowledgement)) {
            throw ValidationException::withMessages([
                'ballot' => 'A ballot has already been submitted for this election.',
            ]);
        }

        return $this->successResponse($user);
    }

    /**
     * A retry of the same submission (double click, dropped connection) carries
     * the same token, so it is recognised as already committed.
     */
    private function acknowledgementFor(User $user, string $submissionToken): string
    {
        return hash_hmac('sha256', $user->getKey().'|'.Str::lower($submissionToken), (string) config('app.key'));
    }

    private function alreadySubmittedWith(Election $election, User $user, string $acknowledgement): bool
    {
        return Participation::query()
            ->where('election_id', $election->getKey())
            ->where('user_id', $user->getKey())
            ->where('acknowledgement', $acknowledgement)
            ->where('status', 'submitted')
            ->exists();
    }

    private function ensureVoterIsOnTheRegister(Election $election, User $user): void
    {
        $isEligible = $election->electorEntries()
            ->where('user_id', $user->getKey())
            ->where('eligible', true)
            ->exists();

        if (! $isEligible) {
            abort(403, 'Your membership is not on the eligible voter register for this election. Contact the election administrator.');
        }
    }

    private function successResponse(User $user): RedirectResponse
    {
        Inertia::clearHistory();

        return redirect()->route('ballot.success')->with('ballot_success_user_id', $user->getKey());
    }
}
