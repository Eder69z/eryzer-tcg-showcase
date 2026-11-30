<?php

namespace App\Domain\Game\Services;

use App\Domain\Game\Contracts\GameEngine;
use App\Domain\Game\Data\CanonicalGameEvent;
use App\Domain\Game\Data\GameAction;
use App\Domain\Game\Data\GameState;
use App\Domain\Game\Data\GameTransition;
use App\Domain\Game\Enums\CanonicalEventType;
use App\Domain\Game\Exceptions\StaleGameState;

final class AssistedGameEngine implements GameEngine
{
    public function apply(GameState $state, GameAction $action): GameTransition
    {
        if ($action->expectedVersion !== $state->version) {
            throw StaleGameState::forVersions($action->expectedVersion, $state->version);
        }

        $event = new CanonicalGameEvent(
            clientActionId: $action->idempotencyKey,
            actorId: $action->actorId,
            type: CanonicalEventType::ActionAccepted,
            stateVersion: $state->version + 1,
            publicPayload: array_merge(['action_type' => $action->type], $action->payload),
        );

        return new GameTransition(
            state: new GameState(
                matchId: $state->matchId,
                ruleSetId: $state->ruleSetId,
                version: $state->version + 1,
                public: $state->public,
                privateByPlayer: $state->privateByPlayer,
            ),
            events: [$event],
        );
    }
}
