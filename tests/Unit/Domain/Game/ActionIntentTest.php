<?php

namespace Tests\Unit\Domain\Game;

use App\Domain\Game\Data\ActionIntent;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class ActionIntentTest extends TestCase
{
    public function test_keeps_targets_choices_and_concurrency_identity_separate(): void
    {
        $intent = new ActionIntent(
            clientActionId: 'action-1',
            expectedVersion: 7,
            actorId: 'player-1',
            actionType: 'play_card',
            sourceInstanceId: 'card-1',
            sourceZone: 'hand',
            mode: 'normal',
            targetInstanceIds: ['target-1'],
            choices: ['effect' => 'draw'],
            costs: ['gold' => 3, 'additional' => ['discard' => 1]],
        );

        self::assertSame(7, $intent->expectedVersion);
        self::assertSame(['target-1'], $intent->targetInstanceIds);
        self::assertSame(['effect' => 'draw'], $intent->choices);
        self::assertSame(['gold' => 3, 'additional' => ['discard' => 1]], $intent->costs);
    }

    public function test_rejects_duplicate_targets(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new ActionIntent('action-1', 1, 'player-1', 'play_card', targetInstanceIds: ['same', 'same']);
    }
}
