<?php

namespace Tests\Unit\Domain\Game;

use App\Domain\Game\Data\ConditionContext;
use App\Domain\Game\Data\ConditionDefinition;
use App\Domain\Game\Enums\ConditionType;
use App\Domain\Game\Rules\ConditionEvaluator;
use PHPUnit\Framework\TestCase;

final class ConditionEvaluatorTest extends TestCase
{
    public function test_every_condition_must_be_satisfied_and_all_failures_are_reported(): void
    {
        $conditions = [
            new ConditionDefinition('active', ConditionType::ControllerIsActivePlayer),
            new ConditionDefinition('vigilia', ConditionType::PhaseIs, ['value' => 'vigilia']),
            new ConditionDefinition('gold', ConditionType::ControlsMinimumGold, ['minimum' => 4]),
            new ConditionDefinition('dragon', ConditionType::ControlsRace, ['race' => 'Dragón', 'minimum' => 2]),
            new ConditionDefinition('unused', ConditionType::OncePerTurn, ['ability_id' => 'ability-1']),
        ];
        $context = new ConditionContext(
            controllerPlayerId: 'player-1',
            activePlayerId: 'player-1',
            phase: 'vigilia',
            step: 'main',
            sourceInstanceId: 'source-1',
            sourceZone: 'defense_line',
            controllerGoldCount: 3,
            opponentGoldCount: 5,
            putGoldThisTurn: false,
            opponentAttackedLastTurn: true,
            abilityUsedThisTurn: ['ability-1' => true],
            controlledRaceCounts: ['dragon' => 1],
        );

        $result = (new ConditionEvaluator)->evaluateAll($conditions, $context);

        self::assertFalse($result->satisfied);
        self::assertSame(['gold', 'dragon', 'unused'], $result->failedConditionIds);
    }

    public function test_imperio_activated_timing_allows_own_vigil_or_talisman_war_priority(): void
    {
        $condition = new ConditionDefinition(
            'imperio-timing',
            ConditionType::ImperioActivatedTiming,
            [],
        );
        $base = ['player-1', 'player-1', 'vigilia', null, 'source-1', 'defense_line', 1, 1, false, false];
        $evaluator = new ConditionEvaluator;

        self::assertTrue($evaluator->evaluateAll([$condition], new ConditionContext(...$base))->satisfied);
        self::assertTrue($evaluator->evaluateAll([$condition], new ConditionContext(
            'player-2', 'player-1', 'batalla_mitologica', 'guerra_talismanes',
            'source-1', 'defense_line', 1, 1, false, false, [], [], 'player-2',
        ))->satisfied);
        self::assertFalse($evaluator->evaluateAll([$condition], new ConditionContext(
            'player-2', 'player-1', 'batalla_mitologica', 'guerra_talismanes',
            'source-1', 'defense_line', 1, 1, false, false, [], [], 'player-1',
        ))->satisfied);
    }

    public function test_empty_condition_set_is_satisfied(): void
    {
        $context = new ConditionContext('player-1', 'player-2', 'final', null, 'source-1', 'cemetery', 0, 0, false, false);

        self::assertTrue((new ConditionEvaluator)->evaluateAll([], $context)->satisfied);
    }
}
