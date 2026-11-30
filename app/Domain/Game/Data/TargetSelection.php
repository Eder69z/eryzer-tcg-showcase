<?php

namespace App\Domain\Game\Data;

final readonly class TargetSelection
{
    /** @param list<string> $instanceIds */
    public function __construct(
        public string $definitionId,
        public array $instanceIds,
    ) {}
}
