<?php

namespace App\Domain\Game\Data;

use App\Domain\Game\Rules\RuleKnowledgeStatus;
use InvalidArgumentException;

final readonly class TurnStructurePolicy
{
    /**
     * @param  list<string>  $phases
     * @param  list<string>  $vigilPipeline
     * @param  list<string>  $battlePipeline
     */
    public function __construct(
        public array $phases,
        public string $firstTurnPhase,
        public string $firstTurnStep,
        public array $vigilPipeline,
        public array $battlePipeline,
        public RuleKnowledgeStatus $zeroAttackersStatus,
        public ?string $zeroAttackersOutcome,
        public AttackCancellationPolicy $attackCancellation,
    ) {
        if ($phases !== ['agrupacion', 'vigilia', 'batalla_mitologica', 'final']) {
            throw new InvalidArgumentException('Turn structure must preserve the documented phase order.');
        }
        if (! in_array($firstTurnPhase, $phases, true)) {
            throw new InvalidArgumentException('The first-turn phase must belong to the documented turn structure.');
        }
        if ($firstTurnStep === '') {
            throw new InvalidArgumentException('The first-turn step cannot be empty.');
        }
        if ($vigilPipeline === [] || $battlePipeline === []) {
            throw new InvalidArgumentException('Turn structure pipelines cannot be empty.');
        }
        if ($zeroAttackersStatus === RuleKnowledgeStatus::Verified && $zeroAttackersOutcome === null) {
            throw new InvalidArgumentException('A verified zero-attacker rule requires an outcome.');
        }
    }
}
