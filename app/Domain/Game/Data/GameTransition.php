<?php

namespace App\Domain\Game\Data;

final readonly class GameTransition
{
    /** @param list<CanonicalGameEvent> $events */
    public function __construct(
        public GameState $state,
        public array $events,
    ) {}
}
