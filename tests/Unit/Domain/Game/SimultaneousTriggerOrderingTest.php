<?php

namespace Tests\Unit\Domain\Game;

use App\Domain\Game\Data\CanonicalGameEvent;
use App\Domain\Game\Data\TriggerInstance;
use App\Domain\Game\Enums\CanonicalEventType;
use App\Domain\Game\Rules\SimultaneousTriggerOrdering;
use DomainException;
use PHPUnit\Framework\TestCase;

final class SimultaneousTriggerOrderingTest extends TestCase
{
    public function test_active_player_group_precedes_inactive_and_each_chooses_its_internal_order(): void
    {
        $plan = (new SimultaneousTriggerOrdering)->plan(
            [
                $this->trigger('inactive-1', 'inactive'),
                $this->trigger('active-1', 'active'),
                $this->trigger('active-2', 'active'),
            ],
            'active',
            'inactive',
        );

        self::assertSame('active', $plan->controllerGroups[0]['controller_player_id']);
        self::assertSame(['active-1', 'active-2'], $plan->controllerGroups[0]['trigger_ids']);
        self::assertTrue($plan->controllerGroups[0]['requires_choice']);
        self::assertSame('inactive', $plan->controllerGroups[1]['controller_player_id']);
        self::assertFalse($plan->controllerGroups[1]['requires_choice']);
    }

    public function test_trigger_owned_by_someone_outside_the_match_fails_closed(): void
    {
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('TRIGGER_CONTROLLER_NOT_IN_MATCH');

        (new SimultaneousTriggerOrdering)->plan(
            [$this->trigger('foreign-1', 'foreign')],
            'active',
            'inactive',
        );
    }

    /** DAR FX agosto-2025, 6.1 pasos C-E (p.18) frente a 4.8 (p.16). */
    public function test_triggers_from_a_card_played_by_the_inactive_player_start_with_that_player(): void
    {
        $played = fn (string $id, string $controller, string $playedBy): TriggerInstance => $this->trigger($id, $controller, CanonicalEventType::CardPlayed, $playedBy);

        self::assertSame(['inactive', 'active'], SimultaneousTriggerOrdering::order(
            [$played('a', 'active', 'inactive'), $played('b', 'inactive', 'inactive')], 'active', 'inactive'));
        self::assertSame(['active', 'inactive'], SimultaneousTriggerOrdering::order(
            [$played('a', 'active', 'active'), $played('b', 'inactive', 'active')], 'active', 'inactive'), 'la jugó el activo');
        self::assertSame(['active', 'inactive'], SimultaneousTriggerOrdering::order(
            [$played('a', 'active', 'inactive'), $this->trigger('b', 'inactive')], 'active', 'inactive'), 'mezcladas con otro evento: regla general');
        self::assertSame(['active', 'inactive'], SimultaneousTriggerOrdering::order(
            [$this->trigger('a', 'active'), $this->trigger('b', 'inactive')], 'active', 'inactive'), 'fuera de jugar una carta');
        self::assertSame(['active', 'inactive'], SimultaneousTriggerOrdering::order([], 'active', 'inactive'));
    }

    private function trigger(string $id, string $controller, CanonicalEventType $type = CanonicalEventType::BlockerDeclared, string $actor = 'active'): TriggerInstance
    {
        return new TriggerInstance(
            id: $id,
            definitionId: 'definition-'.$id,
            definitionHash: str_repeat('a', 64),
            rulesRevision: 'test-rules',
            sourceInstanceId: 'source-'.$id,
            controllerPlayerId: $controller,
            sourceStateVersion: 3,
            optional: false,
            triggeringEvent: new CanonicalGameEvent(
                'action-1',
                $actor,
                $type,
                3,
            ),
        );
    }
}
