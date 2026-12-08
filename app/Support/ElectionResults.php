<?php

namespace App\Support;

use App\Models\Election;
use App\Models\Position;
use App\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use JsonException;
use UnexpectedValueException;

class ElectionResults
{
    /**
     * @return array{
     *     positions: array<int, array{id: string, name: string, candidates: array<int, array{id: string, name: string, specialty: ?string, photoUrl: ?string}>}>,
     *     closesAt: ?string,
     *     metrics: array{membersEnrolled: int, eligibleVoters: int, ballotsCast: int, turnout: float|int},
     *     tallies: array<string, array{votes: array<string, int>, valid: int, void: int}>
     * }
     */
    public function summarize(?Election $election): array
    {
        $positions = $election?->positions()->with('candidates')->get() ?? collect();
        $tallies = $this->tallyBallots(
            $positions,
            $election?->ballotEnvelopes()->get(['ciphertext'])->pluck('ciphertext') ?? [],
        );

        $membersEnrolled = User::query()->where('role', 'voter')->count();
        $eligibleVotersQuery = User::query()->where('role', 'voter');
        // Local demos allow ballot submission without enforcing the first-time password change.
        $passwordChangeBypassEnabled = config('election.allow_unchanged_password_ballots') && ! app()->isProduction();

        if (! $passwordChangeBypassEnabled) {
            $eligibleVotersQuery
                ->where('must_change_password', false)
                ->whereNotNull('password_changed_at');
        }

        $eligibleVoters = $eligibleVotersQuery->count();
        $ballotsCast = $election?->participations()
            ->where('status', 'submitted')
            ->whereNotNull('submitted_at')
            ->count() ?? 0;

        return [
            'positions' => $positions->map(fn ($position): array => [
                'id' => $position->id,
                'name' => $position->name,
                'candidates' => $position->candidates->where('verified', true)->map(fn ($candidate): array => [
                    'id' => $candidate->id,
                    'name' => $candidate->name,
                    'specialty' => $candidate->specialty,
                    'photoUrl' => $candidate->photo_url,
                ])->values()->all(),
            ])->values()->all(),
            'closesAt' => $election?->closes_at?->toIso8601String(),
            'metrics' => [
                'membersEnrolled' => $membersEnrolled,
                'eligibleVoters' => $eligibleVoters,
                'ballotsCast' => $ballotsCast,
                'turnout' => $eligibleVoters > 0 ? round($ballotsCast / $eligibleVoters * 100, 1) : 0,
            ],
            'tallies' => $tallies,
        ];
    }

    /**
     * Count encrypted ballots per position. A missing selection is a void vote; a
     * malformed ballot or a selection outside its position fails the whole count.
     *
     * @param  Collection<int, Position>  $positions  Positions with their candidates loaded.
     * @param  iterable<int, string>  $ciphertexts
     * @return array<string, array{votes: array<string, int>, valid: int, void: int}>
     *
     * @throws UnexpectedValueException
     */
    public function tallyBallots(Collection $positions, iterable $ciphertexts): array
    {
        $tallies = [];

        foreach ($positions as $position) {
            $candidateVotes = [];
            foreach ($position->candidates as $candidate) {
                $candidateVotes[$candidate->id] = 0;
            }

            $tallies[$position->id] = [
                'votes' => $candidateVotes,
                'valid' => 0,
                'void' => 0,
            ];
        }

        foreach ($ciphertexts as $ciphertext) {
            try {
                $ballot = json_decode(Crypt::decryptString($ciphertext), true, 512, JSON_THROW_ON_ERROR);
            } catch (DecryptException|JsonException $exception) {
                throw new UnexpectedValueException('A stored ballot could not be decoded.', previous: $exception);
            }

            if (! is_array($ballot)) {
                throw new UnexpectedValueException('A stored ballot must contain a position-to-candidate map.');
            }

            foreach ($positions as $position) {
                $candidateId = $ballot[$position->id] ?? null;
                if ($candidateId === null) {
                    $tallies[$position->id]['void']++;

                    continue;
                }

                if (! is_string($candidateId) || ! array_key_exists($candidateId, $tallies[$position->id]['votes'])) {
                    throw new UnexpectedValueException('A stored ballot contains a selection outside its position.');
                }

                $tallies[$position->id]['votes'][$candidateId]++;
                $tallies[$position->id]['valid']++;
            }
        }

        return $tallies;
    }
}
