<?php

namespace Tests\Unit\Domain\Game;

use App\Domain\Game\Data\CanonicalGameEvent;
use App\Domain\Game\Enums\CanonicalEventType;
use PHPUnit\Framework\TestCase;

final class CanonicalGameEventTest extends TestCase
{
    public function test_semantic_event_keeps_public_and_private_projections_separate(): void
    {
        $event = new CanonicalGameEvent(
            clientActionId: 'action-1',
            actorId: 'player-1',
            type: CanonicalEventType::CardDrawn,
            stateVersion: 8,
            sourceInstanceId: 'card-1',
            publicPayload: ['count' => 1],
            privatePayloadByPlayer: ['player-1' => ['card_id' => 'card-1']],
        );

        self::assertSame('card_drawn', $event->toArray()['type']);
        self::assertArrayNotHasKey('card_id', $event->publicPayload);
        self::assertSame('card-1', $event->privatePayloadByPlayer['player-1']['card_id']);
    }

    public function test_destroy_and_move_are_distinct_event_types(): void
    {
        self::assertNotSame(CanonicalEventType::CardDestroyed, CanonicalEventType::CardMovedZone);
    }
}
