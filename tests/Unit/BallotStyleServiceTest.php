<?php

namespace Tests\Unit;

use App\Models\Position;
use App\Models\User;
use App\Services\BallotStyleService;
use PHPUnit\Framework\TestCase;

class BallotStyleServiceTest extends TestCase
{
    private BallotStyleService $styles;

    protected function setUp(): void
    {
        parent::setUp();
        $this->styles = new BallotStyleService;
    }

    public function test_only_a_house_officer_gets_the_house_officer_style(): void
    {
        $this->assertSame('house_officer', $this->styles->styleForUser($this->userWith('house_officer')));
        $this->assertSame('general', $this->styles->styleForUser($this->userWith('member')));
        $this->assertSame('general', $this->styles->styleForUser($this->userWith(null)));
    }

    public function test_allowed_scopes_widen_only_for_house_officers(): void
    {
        $this->assertSame(['general'], $this->styles->allowedScopes('general'));
        $this->assertSame(['general', 'house_officers_only'], $this->styles->allowedScopes('house_officer'));
        $this->assertTrue($this->styles->styleAllowsScope('house_officer', 'house_officers_only'));
        $this->assertFalse($this->styles->styleAllowsScope('general', 'house_officers_only'));
    }

    public function test_positions_for_style_filters_restricted_positions_from_the_general_ballot(): void
    {
        $definition = ['positions' => [
            ['id' => 'p1', 'scope' => Position::SCOPE_GENERAL],
            ['id' => 'p2', 'scope' => Position::SCOPE_HOUSE_OFFICERS_ONLY],
            ['id' => 'p3'],
        ]];

        $this->assertSame(['p1', 'p3'], array_column($this->styles->positionsForStyle($definition, 'general'), 'id'));
        $this->assertSame(['p1', 'p2', 'p3'], array_column($this->styles->positionsForStyle($definition, 'house_officer'), 'id'));
    }

    private function userWith(?string $memberType): User
    {
        $user = new User;
        $user->member_type = $memberType;

        return $user;
    }
}
