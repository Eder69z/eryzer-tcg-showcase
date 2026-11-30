<?php

namespace App\Domain\Game\Data;

use App\Domain\Game\Rules\RuleKnowledgeStatus;
use InvalidArgumentException;

final readonly class AttackCancellationPolicy
{
    public function __construct(
        public RuleKnowledgeStatus $status,
        public ?bool $returnsAttackersToDefense,
        public ?bool $endsTalismanWar,
    ) {
        if ($status === RuleKnowledgeStatus::Verified
            && ($returnsAttackersToDefense === null || $endsTalismanWar === null)) {
            throw new InvalidArgumentException('Verified attack cancellation requires complete behavior.');
        }
    }
}
