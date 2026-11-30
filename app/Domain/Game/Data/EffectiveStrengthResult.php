<?php

namespace App\Domain\Game\Data;

use App\Domain\Game\Rules\RuleKnowledgeStatus;

final readonly class EffectiveStrengthResult
{
    /** @param list<array<string,mixed>> $trace */
    public function __construct(
        public int $printedStrength,
        public int $effectiveStrength,
        public RuleKnowledgeStatus $status,
        public array $trace,
    ) {}
}
