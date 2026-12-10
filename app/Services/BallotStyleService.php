<?php

namespace App\Services;

use App\Models\Position;
use App\Models\User;

/**
 * The single source of truth for which positions a voter may vote on. A voter's
 * ballot style is derived on the server from their recorded member type, never
 * from anything the client sends. Members get the general ballot; House Officers
 * get the general positions plus the House-Officers-only positions.
 *
 * @phpstan-type DefinitionPosition array{id: string, name: string, method: string, allowsAbstention: bool, scope: string, candidateIds: list<string>}
 */
class BallotStyleService
{
    public const STYLE_GENERAL = 'general';

    public const STYLE_HOUSE_OFFICER = 'house_officer';

    /**
     * The anonymous ballot styles, in a fixed order. Recorded inside the
     * encrypted ballot so the count knows which positions a ballot carried,
     * without linking a style to a voter.
     *
     * @return list<string>
     */
    public static function styles(): array
    {
        return [self::STYLE_GENERAL, self::STYLE_HOUSE_OFFICER];
    }

    public function styleForUser(User $user): string
    {
        return $user->member_type === 'house_officer'
            ? self::STYLE_HOUSE_OFFICER
            : self::STYLE_GENERAL;
    }

    /**
     * The position scopes a ballot style may vote on.
     *
     * @return list<string>
     */
    public function allowedScopes(string $style): array
    {
        return $style === self::STYLE_HOUSE_OFFICER
            ? [Position::SCOPE_GENERAL, Position::SCOPE_HOUSE_OFFICERS_ONLY]
            : [Position::SCOPE_GENERAL];
    }

    public function styleAllowsScope(string $style, string $scope): bool
    {
        return in_array($scope, $this->allowedScopes($style), true);
    }

    /**
     * The subset of a frozen definition's positions that the given style votes
     * on, in the definition's order.
     *
     * @param  array<string, mixed>  $definition
     * @return list<DefinitionPosition>
     */
    public function positionsForStyle(array $definition, string $style): array
    {
        $scopes = $this->allowedScopes($style);

        return array_values(array_filter(
            $definition['positions'],
            fn (array $position): bool => in_array($position['scope'] ?? Position::SCOPE_GENERAL, $scopes, true),
        ));
    }
}
