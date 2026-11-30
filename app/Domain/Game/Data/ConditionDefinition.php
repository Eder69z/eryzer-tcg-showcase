<?php

namespace App\Domain\Game\Data;

use App\Domain\Game\Enums\ConditionType;

final readonly class ConditionDefinition
{
    /** @param array<string,mixed> $parameters */
    public function __construct(
        public string $id,
        public ConditionType $type,
        public array $parameters = [],
    ) {}
}
