<?php

namespace App\Domain\Game\Data;

final readonly class ConditionEvaluation
{
    /** @param list<string> $failedConditionIds */
    public function __construct(
        public bool $satisfied,
        public array $failedConditionIds,
    ) {}
}
