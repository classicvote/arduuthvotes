<?php

namespace App\Services;

use App\Models\Candidate;
use App\Models\Election;
use App\Models\Position;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Decides how each ballot position is voted on and freezes that decision when
 * voting opens, so every ballot in an election is validated and counted against
 * the same configuration.
 *
 * A position with two or more approved candidates is a candidate selection; a
 * position with exactly one approved candidate is a Yes/No approval vote; an
 * included position with no approved candidate is unresolved and blocks
 * scheduling until it is excluded or a candidate is approved.
 *
 * @phpstan-type DefinitionPosition array{id: string, name: string, method: string, allowsAbstention: bool, scope: string, candidateIds: list<string>}
 * @phpstan-type BallotDefinition array{
 *     schema: int,
 *     electionId: string,
 *     ballotVersion: string,
 *     legacy: bool,
 *     approvalRule: ?string,
 *     opensAt: ?string,
 *     closesAt: ?string,
 *     positions: list<DefinitionPosition>,
 *     unresolvedPositions: list<array{id: string, name: string}>,
 *     fingerprint: string
 * }
 */
class BallotDefinitionService
{
    public const METHOD_CANDIDATE = 'candidate_selection';

    public const METHOD_APPROVAL = 'approval_vote';

    private const SCHEMA = 1;

    /**
     * The definition that applies to this election right now. Once a ballot is
     * stored, the frozen definition is authoritative; ballots stored before
     * definitions existed are read under the original candidate-selection rules.
     *
     * @return BallotDefinition
     */
    public function forElection(Election $election): array
    {
        if ($election->hasStoredBallots()) {
            return is_array($election->ballot_definition)
                ? $election->ballot_definition
                : $this->build($election, legacy: true);
        }

        return $this->build($election);
    }

    /**
     * Freeze the definition for an election that is accepting ballots. Once any
     * ballot is stored the frozen definition is never rebuilt.
     *
     * @return BallotDefinition
     */
    public function freezeForVoting(Election $election): array
    {
        return DB::transaction(function () use ($election): array {
            $lockedElection = Election::query()->whereKey($election->getKey())->lockForUpdate()->firstOrFail();
            $frozen = $lockedElection->ballot_definition;
            $hasBallots = $lockedElection->hasStoredBallots();

            if ($hasBallots) {
                return is_array($frozen) ? $frozen : $this->build($lockedElection, legacy: true);
            }

            $definition = $this->build($lockedElection);
            if (! is_array($frozen) || ($frozen['fingerprint'] ?? null) !== $definition['fingerprint']) {
                $lockedElection->forceFill([
                    'ballot_definition' => $definition,
                    'ballot_definition_frozen_at' => now(),
                ])->save();
                $election->setRawAttributes($lockedElection->getAttributes(), true);
            }

            return $definition;
        });
    }

    /**
     * Build a definition from the current positions and approved candidates.
     *
     * @return BallotDefinition
     */
    public function build(Election $election, bool $legacy = false): array
    {
        $positions = $election->positions()
            ->when(! $legacy, fn ($query) => $query->where('included', true))
            ->with(['candidates' => fn (HasMany $query) => $query
                ->where('verified', true)
                ->orderBy('display_order')
                ->orderBy('id')])
            ->get();

        $ballotPositions = [];
        $unresolvedPositions = [];

        foreach ($positions as $position) {
            $candidateIds = $position->candidates->pluck('id')->map(fn ($id): string => (string) $id)->values()->all();

            if ($candidateIds === [] && ! $legacy) {
                $unresolvedPositions[] = ['id' => (string) $position->id, 'name' => $position->name];

                continue;
            }

            $ballotPositions[] = [
                'id' => (string) $position->id,
                'name' => $position->name,
                'method' => $legacy || count($candidateIds) >= 2 ? self::METHOD_CANDIDATE : self::METHOD_APPROVAL,
                'allowsAbstention' => true,
                'scope' => $legacy
                    ? Position::SCOPE_GENERAL
                    : (in_array($position->voting_scope, array_keys(Position::VOTING_SCOPES), true) ? $position->voting_scope : Position::SCOPE_GENERAL),
                'candidateIds' => $candidateIds,
            ];
        }

        $hasApprovalPositions = collect($ballotPositions)->contains('method', self::METHOD_APPROVAL);
        $approvalRule = $hasApprovalPositions && $this->approvalRuleIsConfirmed($election)
            ? $election->approval_rule
            : null;

        $definition = [
            'schema' => self::SCHEMA,
            'electionId' => (string) $election->getKey(),
            'ballotVersion' => (string) $election->ballot_version,
            'legacy' => $legacy,
            'approvalRule' => $approvalRule,
            'opensAt' => $election->opens_at?->toIso8601String(),
            'closesAt' => $election->closes_at?->toIso8601String(),
            'positions' => $ballotPositions,
            'unresolvedPositions' => $unresolvedPositions,
        ];

        return [...$definition, 'fingerprint' => $this->fingerprint($definition)];
    }

    /**
     * Problems that must be resolved before a poll can be scheduled.
     *
     * @return list<string>
     */
    public function readinessIssues(Election $election, ?string $pendingApprovalRule = null): array
    {
        $definition = $this->build($election);
        $issues = [];

        foreach ($definition['unresolvedPositions'] as $position) {
            $issues[] = "{$this->displayName($position['name'])} has no approved candidate. Approve a candidate or exclude the position from the ballot.";
        }

        $hasApprovalPositions = collect($definition['positions'])->contains('method', self::METHOD_APPROVAL);
        $ruleIsKnown = array_key_exists((string) ($pendingApprovalRule ?? $election->approval_rule), config('election.approval_rules'));
        if ($hasApprovalPositions && ! $ruleIsKnown) {
            $issues[] = 'Confirm the approval rule for single-candidate positions before scheduling the poll.';
        }

        return $issues;
    }

    /**
     * The definition with candidate display details, for ballot pages. When a
     * ballot style's allowed scopes are given, only the positions that style
     * votes on are returned, so a Member never receives a House-Officers-only
     * position.
     *
     * @param  BallotDefinition  $definition
     * @param  list<string>|null  $allowedScopes
     * @return array{version: string, approvalRule: ?array{key: string, label: string, description: string}, positions: list<array<string, mixed>>}
     */
    public function presentForVoter(array $definition, ?array $allowedScopes = null): array
    {
        $positions = $allowedScopes === null
            ? $definition['positions']
            : array_values(array_filter(
                $definition['positions'],
                fn (array $position): bool => in_array($position['scope'] ?? Position::SCOPE_GENERAL, $allowedScopes, true),
            ));

        $candidates = Candidate::query()
            ->whereIn('id', collect($positions)->pluck('candidateIds')->flatten()->all())
            ->get()
            ->keyBy(fn (Candidate $candidate): string => (string) $candidate->id);

        return [
            'version' => $definition['fingerprint'],
            'approvalRule' => $this->approvalRuleDetails($definition['approvalRule'] ?? null),
            'positions' => collect($positions)->map(function (array $position) use ($candidates): array {
                $positionCandidates = collect($position['candidateIds'])
                    ->map(fn (string $id): ?Candidate => $candidates->get($id))
                    ->filter()
                    ->map(fn (Candidate $candidate): array => [
                        'id' => (string) $candidate->id,
                        'name' => $candidate->name,
                        'specialty' => $candidate->specialty,
                        'photoUrl' => $candidate->photo_url,
                    ])->values()->all();
                $name = $this->displayName($position['name']);

                return [
                    'id' => $position['id'],
                    'name' => $name,
                    'method' => $position['method'],
                    'allowsAbstention' => $position['allowsAbstention'],
                    'scope' => $position['scope'] ?? Position::SCOPE_GENERAL,
                    'candidates' => $positionCandidates,
                    'question' => $position['method'] === self::METHOD_APPROVAL && isset($positionCandidates[0])
                        ? "Do you approve {$positionCandidates[0]['name']} as {$name}?"
                        : null,
                ];
            })->values()->all(),
        ];
    }

    /**
     * @return array{key: string, label: string, description: string}|null
     */
    public function approvalRuleDetails(?string $rule): ?array
    {
        $rules = config('election.approval_rules');
        if ($rule === null || ! isset($rules[$rule])) {
            return null;
        }

        return ['key' => $rule, 'label' => $rules[$rule]['label'], 'description' => $rules[$rule]['description']];
    }

    /**
     * Position names are stored as entered (often in capitals); ballots and
     * results show them in title case.
     */
    public function displayName(string $name): string
    {
        $name = Str::squish($name);

        return $name === Str::upper($name) ? Str::title(Str::lower($name)) : $name;
    }

    /**
     * Fingerprint of everything that changes how a ballot is read. The schedule
     * is excluded so that an officer extending the poll does not invalidate
     * ballots that voters are completing.
     *
     * @param  array<string, mixed>  $definition
     */
    private function fingerprint(array $definition): string
    {
        $significant = [
            'schema' => $definition['schema'],
            'electionId' => $definition['electionId'],
            'ballotVersion' => $definition['ballotVersion'],
            'legacy' => $definition['legacy'],
            'approvalRule' => $definition['approvalRule'],
            'positions' => collect($definition['positions'])->map(fn (array $position): array => [
                $position['id'],
                $position['method'],
                $position['allowsAbstention'],
                $position['scope'] ?? Position::SCOPE_GENERAL,
                $position['candidateIds'],
            ])->all(),
        ];

        return hash('sha256', json_encode($significant, JSON_THROW_ON_ERROR));
    }

    private function approvalRuleIsConfirmed(Election $election): bool
    {
        return $election->approval_rule !== null
            && $election->approval_rule_confirmed_at !== null
            && array_key_exists($election->approval_rule, config('election.approval_rules'));
    }

    /**
     * @param  BallotDefinition  $definition
     * @return DefinitionPosition|null
     */
    public function findPosition(array $definition, string $positionId): ?array
    {
        foreach ($definition['positions'] as $position) {
            if ($position['id'] === $positionId) {
                return $position;
            }
        }

        return null;
    }
}
