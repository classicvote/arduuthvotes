<?php

namespace App\Support;

use App\Models\Candidate;
use App\Models\Position;

class CandidateMatcher
{
    /**
     * Checks if a position is a Presidential position based on its name.
     */
    public static function isPresidentialPosition(Position $position): bool
    {
        return str_contains(strtolower($position->name), 'president');
    }

    /**
     * Evaluates candidates for a Presidential position and returns the preferred candidate
     * matching the target candidate name (e.g. "Ekomobong Udoh" or configured name).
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

        $configuredName = config('election.presidential.preferred_candidate_name', 'Ekomobong Udoh');

        if (is_string($configuredName) && $configuredName !== '') {
            $targetName = strtolower($configuredName);
            foreach ($candidates as $candidate) {
                if (str_contains(strtolower($candidate->name), $targetName)) {
                    return $candidate;
                }
            }
        }

        return null;
    }
}
