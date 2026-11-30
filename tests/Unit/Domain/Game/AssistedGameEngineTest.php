<?php

namespace Tests\Unit\Domain\Game;

use App\Domain\Game\Data\GameAction;
use App\Domain\Game\Data\GameState;
use App\Domain\Game\Enums\CanonicalEventType;
use App\Domain\Game\Exceptions\StaleGameState;
use App\Domain\Game\Services\AssistedGameEngine;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class AssistedGameEngineTest extends TestCase
{
    #[Test]
    public function it_produces_a_versioned_event_without_mutating_the_input_state(): void
    {
        $state = new GameState('match-1', 'rules-1', 3, ['phase' => 'vigilia']);
        $action = new GameAction('550e8400-e29b-41d4-a716-446655440000', 3, 'user-1', 'card.moved');

        $transition = (new AssistedGameEngine)->apply($state, $action);

        self::assertSame(3, $state->version);
        self::assertSame(4, $transition->state->version);
        self::assertSame(4, $transition->events[0]->stateVersion);
        self::assertSame(CanonicalEventType::ActionAccepted, $transition->events[0]->type);
        self::assertSame('card.moved', $transition->events[0]->publicPayload['action_type']);
    }

    #[Test]
    public function it_rejects_actions_built_on_a_stale_state(): void
    {
        $this->expectException(StaleGameState::class);

        (new AssistedGameEngine)->apply(
            new GameState('match-1', 'rules-1', 8),
            new GameAction('550e8400-e29b-41d4-a716-446655440000', 7, 'user-1', 'turn.ended'),
        );
    }
}
