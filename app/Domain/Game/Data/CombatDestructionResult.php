<?php

namespace App\Domain\Game\Data;

final readonly class CombatDestructionResult
{
    /**
     * @param  list<string>  $destroyedInstanceIds
     * @param  array<string,string>  $preventedReasonByInstanceId
     * @param  list<string>  $consumedPreventionIds
     */
    public function __construct(
        public array $destroyedInstanceIds,
        public array $preventedReasonByInstanceId,
        public array $consumedPreventionIds,
    ) {}
}
