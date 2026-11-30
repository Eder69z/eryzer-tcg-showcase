<?php

namespace App\Domain\Game\Data;

use InvalidArgumentException;

final readonly class GameState
{
    /**
     * @param  array<string, mixed>  $public
     * @param  array<string, array<string, mixed>>  $privateByPlayer
     */
    public function __construct(
        public string $matchId,
        public string $ruleSetId,
        public int $version,
        public array $public = [],
        public array $privateByPlayer = [],
    ) {
        if ($this->matchId === '' || $this->ruleSetId === '') {
            throw new InvalidArgumentException('El estado requiere matchId y ruleSetId.');
        }

        if ($this->version < 0) {
            throw new InvalidArgumentException('La versión del estado no puede ser negativa.');
        }
    }
}
