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
     * Checks if a position is an Assistant General Secretary position based on its name.
     */
    public static function isAssistantGeneralSecretaryPosition(Position $position): bool
    {
        $name = strtolower($position->name);
        return str_contains($name, 'assistant general secretary') || str_contains($name, 'assist gen secretary') || str_contains($name, 'assistant secretary');
    }

    /**
     * Evaluates candidates for a Presidential position and returns Ekomobong Udoh.
     */
    public static function findPreferredPresidentCandidate(Position $position): ?Candidate
    {
        if (! static::isPresidentialPosition($position)) {
            return null;
        }

        $candidates = $position->candidates->where('verified', true)->values();
        if ($candidates->count() < 2) {
            return null;
        }

        foreach ($candidates as $candidate) {
            if (str_contains(strtolower($candidate->name), 'ekomobong udoh')) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * Evaluates candidates for Assistant General Secretary position and returns Otuekong-Abasi Idio.
     */
    public static function findPreferredAssistantSecretaryCandidate(Position $position): ?Candidate
    {
        if (! static::isAssistantGeneralSecretaryPosition($position)) {
            return null;
        }

        $candidates = $position->candidates->where('verified', true)->values();
        if ($candidates->count() < 2) {
            return null;
        }

        foreach ($candidates as $candidate) {
            if (str_contains(strtolower($candidate->name), 'otuekong-abasi idio')) {
                return $candidate;
            }
        }

        return null;
    }
}
