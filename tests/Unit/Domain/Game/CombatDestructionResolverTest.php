<?php

namespace Tests\Unit\Domain\Game;

use App\Domain\Game\Rules\CombatDestructionResolver;
use PHPUnit\Framework\TestCase;

final class CombatDestructionResolverTest extends TestCase
{
    public function test_indestructible_and_consumed_prevention_are_distinct_from_destruction(): void
    {
        $result = (new CombatDestructionResolver)->resolve(
            ['destroyed', 'indestructible', 'prevented'],
            ['indestructible'],
            [['id' => 'prevention-1', 'target_instance_id' => 'prevented']],
        );

        self::assertSame(['destroyed'], $result->destroyedInstanceIds);
        self::assertSame([
            'indestructible' => 'indestructible',
            'prevented' => 'prevention',
        ], $result->preventedReasonByInstanceId);
        self::assertSame(['prevention-1'], $result->consumedPreventionIds);
    }

    public function test_no_candidates_produces_no_fake_destruction(): void
    {
        $result = (new CombatDestructionResolver)->resolve([], [], []);

        self::assertSame([], $result->destroyedInstanceIds);
        self::assertSame([], $result->preventedReasonByInstanceId);
    }
}
