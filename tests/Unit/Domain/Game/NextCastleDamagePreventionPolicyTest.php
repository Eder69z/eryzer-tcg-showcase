<?php

namespace Tests\Unit\Domain\Game;

use App\Domain\Game\Rules\NextCastleDamagePreventionPolicy;
use PHPUnit\Framework\TestCase;

final class NextCastleDamagePreventionPolicyTest extends TestCase
{
    public function test_only_the_next_damage_for_the_matching_player_is_consumed(): void
    {
        $policy = new NextCastleDamagePreventionPolicy;
        $state = ['damage_preventions' => [[
            'id' => 'piruquina-1',
            'kind' => 'combat_damage',
            'player_id' => 'defender',
            'remaining_uses' => 1,
        ]]];

        $wrongPlayer = $policy->consume($state, 'other');
        self::assertNull($wrongPlayer['prevention_id']);
        self::assertCount(1, $wrongPlayer['state']['damage_preventions']);

        $prevented = $policy->consume($state, 'defender');
        self::assertSame('piruquina-1', $prevented['prevention_id']);
        self::assertSame([], $prevented['state']['damage_preventions']);

        $next = $policy->consume($prevented['state'], 'defender');
        self::assertNull($next['prevention_id']);
    }

    public function test_unlimited_prevention_remains_available_for_every_combat_until_it_expires(): void
    {
        $policy = new NextCastleDamagePreventionPolicy;
        $state = ['damage_preventions' => [[
            'id' => 'quicavi-1',
            'kind' => 'castle_damage',
            'player_id' => 'defender',
            'remaining_uses' => null,
        ]]];

        $first = $policy->consume($state, 'defender');
        $second = $policy->consume($first['state'], 'defender');

        self::assertSame('quicavi-1', $first['prevention_id']);
        self::assertSame('quicavi-1', $second['prevention_id']);
        self::assertCount(1, $second['state']['damage_preventions']);
    }
}
