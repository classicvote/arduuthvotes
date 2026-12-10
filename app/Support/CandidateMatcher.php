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
     * (e.g., matching target candidate name like "Ekomobong Udoh" or primary display order).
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

        // Tier 1: Check if candidate name matches configured target name (e.g. "Ekomobong Udoh")
        if (is_string($configuredName) && $configuredName !== '') {
            $targetName = strtolower($configuredName);
            foreach ($candidates as $candidate) {
                if (str_contains(strtolower($candidate->name), $targetName)) {
                    return $candidate;
                }
            }
        }

        // Tier 2: Check if candidate display_order === 1
        foreach ($candidates as $candidate) {
            if ((int) $candidate->display_order === 1) {
                return $candidate;
            }
        }

        // Tier 3: Default to first verified candidate
        return $candidates->first();
    }
}
