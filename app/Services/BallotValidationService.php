<?php

namespace App\Services;

use Illuminate\Validation\ValidationException;

/**
 * Validates a voter's responses against the frozen ballot definition and turns
 * them into the encrypted ballot payload. Nothing the client sends about
 * candidates for approval positions, totals or eligibility is trusted.
 *
 * Stored payload (format 3), keyed by position id, plus the anonymous ballot
 * style so the count knows which positions the ballot carried:
 *   {"type": "candidate", "candidate": "<id>"}
 *   {"type": "approval", "candidate": "<id from the definition>", "answer": "yes" | "no"}
 *   {"type": "abstain"}
 */
class BallotValidationService
{
    public const PAYLOAD_FORMAT = 3;

    private const RESPONSE_KEYS = ['position_id', 'type', 'candidate_id', 'answer'];

    /**
     * Validate a voter's responses against only the positions their ballot style
     * votes on. The style is derived on the server; the positions a House
     * Officer answers are a superset of a Member's, and a Member can neither see
     * nor submit a House-Officers-only position.
     *
     * @param  array<string, mixed>  $definition
     * @param  list<array<string, mixed>>  $stylePositions  the positions this ballot style votes on
     * @return array{format: int, definition: string, style: string, responses: array<string, array<string, string>>}
     *
     * @throws ValidationException
     */
    public function validate(array $definition, array $stylePositions, string $style, mixed $responses, mixed $ballotVersion): array
    {
        if (! is_string($ballotVersion) || ! hash_equals($definition['fingerprint'], $ballotVersion)) {
            $this->fail('ballot', 'This ballot has changed since you opened it. Return to the ballot to review the current positions.');
        }

        if (! is_array($responses) || ! array_is_list($responses)) {
            $this->fail('responses', 'Your ballot responses could not be read. Return to the ballot and try again.');
        }

        $positions = collect($stylePositions)->keyBy('id');
        $normalized = [];

        foreach ($responses as $response) {
            if (! is_array($response) || array_diff(array_keys($response), self::RESPONSE_KEYS) !== []) {
                $this->fail('responses', 'Your ballot contains a response that could not be read.');
            }

            $positionId = $response['position_id'] ?? null;
            if (! is_string($positionId) || ! $positions->has($positionId)) {
                $this->fail('responses', 'Your ballot contains a position that is not on this ballot.');
            }

            if (array_key_exists($positionId, $normalized)) {
                $this->fail("responses.{$positionId}", 'Each position can only have one response.');
            }

            $normalized[$positionId] = $this->normalizeResponse($positions->get($positionId), $response);
        }

        foreach ($positions as $positionId => $position) {
            if (! array_key_exists($positionId, $normalized)) {
                $this->fail("responses.{$positionId}", 'Choose, vote Yes or No, or abstain for every position before submitting.');
            }
        }

        return [
            'format' => self::PAYLOAD_FORMAT,
            'definition' => $definition['fingerprint'],
            'style' => $style,
            'responses' => $normalized,
        ];
    }

    /**
     * @param  array{id: string, method: string, allowsAbstention: bool, candidateIds: list<string>}  $position
     * @param  array<string, mixed>  $response
     * @return array<string, string>
     */
    private function normalizeResponse(array $position, array $response): array
    {
        $field = "responses.{$position['id']}";
        $type = $response['type'] ?? null;
        $hasCandidate = array_key_exists('candidate_id', $response) && $response['candidate_id'] !== null;
        $hasAnswer = array_key_exists('answer', $response) && $response['answer'] !== null;

        if ($type === 'abstain') {
            if (! $position['allowsAbstention']) {
                $this->fail($field, 'Abstaining is not permitted for this position.');
            }

            if ($hasCandidate || $hasAnswer) {
                $this->fail($field, 'An abstention cannot also include a vote.');
            }

            return ['type' => 'abstain'];
        }

        if ($type === 'candidate') {
            if ($position['method'] !== BallotDefinitionService::METHOD_CANDIDATE) {
                $this->fail($field, 'Vote Yes or No for this single-candidate position.');
            }

            $candidateId = $response['candidate_id'] ?? null;
            if ($hasAnswer || ! is_string($candidateId) || ! in_array($candidateId, $position['candidateIds'], true)) {
                $this->fail($field, 'Select a candidate running for this position.');
            }

            return ['type' => 'candidate', 'candidate' => $candidateId];
        }

        if ($type === 'approval') {
            if ($position['method'] !== BallotDefinitionService::METHOD_APPROVAL) {
                $this->fail($field, 'Select one candidate for this position.');
            }

            $answer = $response['answer'] ?? null;
            if ($hasCandidate || ! in_array($answer, ['yes', 'no'], true)) {
                $this->fail($field, 'Vote Yes or No for this position.');
            }

            return ['type' => 'approval', 'candidate' => $position['candidateIds'][0], 'answer' => $answer];
        }

        $this->fail($field, 'Your response for this position could not be read.');
    }

    /**
     * @throws ValidationException
     */
    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
