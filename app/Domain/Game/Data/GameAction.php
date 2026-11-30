<?php

namespace App\Domain\Game\Data;

use InvalidArgumentException;

final readonly class GameAction
{
    /** @param array<string, mixed> $payload */
    public function __construct(
        public string $idempotencyKey,
        public int $expectedVersion,
        public string $actorId,
        public string $type,
        public array $payload = [],
    ) {
        if ($this->expectedVersion < 0) {
            throw new InvalidArgumentException('La versión esperada no puede ser negativa.');
        }

        if ($this->idempotencyKey === '' || $this->actorId === '' || $this->type === '') {
            throw new InvalidArgumentException('La acción requiere idempotencyKey, actorId y type.');
        }
    }
}
