<?php

namespace App\Domain\Game\Data;

use InvalidArgumentException;

final readonly class CostSnapshot
{
    /**
     * @param  list<array{id:?string,requested_amount:int,applied_amount:int,source:array<string,mixed>}>  $modifiers
     * @param  list<array<string,mixed>>  $additionalCosts
     */
    public function __construct(
        public int $printedGold,
        public int $effectiveGold,
        public int $minimumGold,
        public array $modifiers = [],
        public array $additionalCosts = [],
    ) {
        if ($printedGold < 0 || $effectiveGold < 0 || $minimumGold < 0) {
            throw new InvalidArgumentException('Gold costs cannot be negative.');
        }
        if ($effectiveGold < $minimumGold) {
            throw new InvalidArgumentException('Effective Gold cannot be below the ruleset minimum.');
        }
    }

    /** @return array<string,mixed> */
    public function toArray(): array
    {
        return [
            'printed_gold' => $this->printedGold,
            'effective_gold' => $this->effectiveGold,
            'minimum_gold' => $this->minimumGold,
            'modifiers' => $this->modifiers,
            'additional_costs' => $this->additionalCosts,
        ];
    }
}
