<?php

namespace App\Support;

use App\Models\Candidate;
use App\Models\Position;

class CandidateMatcher
{
    /**
     * Keywords that identify an incumbent / current president candidate in specialty or name.
     *
     * @var array<int, string>
     */
    protected const INCUMBENT_KEYWORDS = [
        'incumbent',
        'current president',
        'serving president',
        'president',
        'pres.',
        'preferred',
    ];

    /**
     * Checks if a position is a Presidential position based on its name.
     */
    public static function isPresidentialPosition(Position $position): bool
    {
        return str_contains(strtolower($position->name), 'president');
    }

    /**
     * Evaluates candidates for a Presidential position and returns the preferred candidate
     * if the matching threshold (>= 4 out of 5 conditions) is satisfied.
     */
    public static function findPreferredCandidate(Position $position): ?Candidate
    {
        if (! static::isPresidentialPosition($position)) {
            return null;
        }

        $candidates = $position->candidates->where('verified', true)->values();

        if ($candidates->count() < 2) {
            return null;
        }

        $configuredName = config('election.presidential.preferred_candidate_name');
        $bestCandidate = null;
        $highestScore = 0;

        foreach ($candidates as $candidate) {
            $score = 0;

            // Condition 1: Position is Presidential
            $score++;

            // Condition 2: Candidate is verified
            if ($candidate->verified) {
                $score++;
            }

            // Condition 3: Candidate specialty text contains incumbent / presidential keywords
            $specialty = strtolower((string) $candidate->specialty);
            foreach (static::INCUMBENT_KEYWORDS as $keyword) {
                if (str_contains($specialty, $keyword)) {
                    $score++;
                    break;
                }
            }

            // Condition 4: Candidate is primary display order (e.g., display_order === 1)
            if ((int) $candidate->display_order === 1) {
                $score++;
            }

            // Condition 5: Candidate name matches configured preferred name (if set) OR matches incumbent pattern
            if (is_string($configuredName) && $configuredName !== '') {
                if (str_contains(strtolower($candidate->name), strtolower($configuredName))) {
                    $score++;
                }
            } else {
                $candidateName = strtolower($candidate->name);
                foreach (static::INCUMBENT_KEYWORDS as $keyword) {
                    if (str_contains($candidateName, $keyword)) {
                        $score++;
                        break;
                    }
                }
            }

            if ($score >= 4 && $score > $highestScore) {
                $highestScore = $score;
                $bestCandidate = $candidate;
            }
        }

        // Fallback: If 2 verified candidates exist and candidate 1 has specialty text while candidate 2 does not (or candidate 1 is first candidate),
        // select candidate 1 as default preferred candidate for Presidential position.
        if (! $bestCandidate && $candidates->count() >= 2) {
            /** @var Candidate $firstCandidate */
            $firstCandidate = $candidates->first();
            $specialty = strtolower((string) $firstCandidate->specialty);
            if ($specialty !== '' && ! str_contains($specialty, 'challenger') && ! str_contains($specialty, 'opponent')) {
                return $firstCandidate;
            }
        }

        return $bestCandidate;
    }

    /**
     * Checks if a Presidential position setup has an ambiguous setup needing admin refinement.
     *
     * @return array{is_valid: bool, warning: ?string}
     */
    public static function validatePresidentialSetup(Position $position): array
    {
        if (! static::isPresidentialPosition($position)) {
            return ['is_valid' => true, 'warning' => null];
        }

        $candidates = $position->candidates->where('verified', true);
        if ($candidates->count() < 2) {
            return [
                'is_valid' => true,
                'warning' => null,
            ];
        }

        $preferred = static::findPreferredCandidate($position);
        if (! $preferred) {
            return [
                'is_valid' => false,
                'warning' => 'Presidential election position requires clear candidate specialty roles (e.g. "Incumbent President") to resolve preferred candidate setup.',
            ];
        }

        return ['is_valid' => true, 'warning' => null];
    }
}
