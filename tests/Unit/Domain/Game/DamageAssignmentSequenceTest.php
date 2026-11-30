<?php

namespace Tests\Unit\Domain\Game;

use App\Domain\Game\Data\DamageAssignmentState;
use App\Domain\Game\Enums\DamageAssignmentStep;
use App\Domain\Game\Enums\GameFormat;
use App\Domain\Game\Rules\DamageAssignmentSequence;
use DomainException;
use PHPUnit\Framework\TestCase;

final class DamageAssignmentSequenceTest extends TestCase
{
    public function test_imperio_keeps_start_windows_before_calculation(): void
    {
        $state = (new DamageAssignmentSequence)->start(GameFormat::Imperio);

        self::assertSame([
            'start_triggers',
            'start_cards',
            'calculate',
            'before_damage_responses',
            'deal_damage',
            'destroy_combatants',
            'apply_destruction',
            'damage_triggers',
            'destruction_triggers',
            'complete',
        ], $state->toArray()['sequence']);
    }

    public function test_furia_extendido_keeps_three_distinct_response_and_replacement_windows(): void
    {
        $state = (new DamageAssignmentSequence)->start(GameFormat::FuriaExtendido);

        self::assertSame([
            'calculate',
            'before_damage_responses',
            'damage_replacements',
            'deal_damage',
            'after_damage_responses',
            'destroy_combatants',
            'destruction_prevention',
            'apply_destruction',
            'damage_triggers',
            'destruction_triggers',
            'complete',
        ], $state->toArray()['sequence']);
    }

    public function test_calculation_must_be_persisted_before_advancing(): void
    {
        $state = new DamageAssignmentState([
            DamageAssignmentStep::Calculate,
            DamageAssignmentStep::Complete,
        ]);

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('DAMAGE_CALCULATION_REQUIRED');
        $state->advance();
    }

    public function test_state_round_trips_without_losing_the_calculation(): void
    {
        $state = new DamageAssignmentState([
            DamageAssignmentStep::Calculate,
            DamageAssignmentStep::DealDamage,
            DamageAssignmentStep::Complete,
        ]);
        $advanced = $state->advance(['total_castle_damage' => 4]);

        self::assertSame($advanced->toArray(), DamageAssignmentState::fromArray($advanced->toArray())->toArray());
    }
}
