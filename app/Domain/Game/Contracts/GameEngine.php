<?php

namespace App\Domain\Game\Contracts;

use App\Domain\Game\Data\GameAction;
use App\Domain\Game\Data\GameState;
use App\Domain\Game\Data\GameTransition;

interface GameEngine
{
    public function apply(GameState $state, GameAction $action): GameTransition;
}
