<?php

namespace App\Domain\Game\Data;

final readonly class CombatAssignmentResult
{
    /**
     * @param  list<string>  $destroyedAttackerIds
     * @param  list<string>  $destroyedBlockerIds
     * @param  array<string,int>  $castleDamageByAttacker
     * @param  array<string,list<string>>  $attackerDestructionChoices  Por bloqueador múltiple (Benkei):
     *                                                                  atacantes entre los que el defensor elige cuál muere.
     */
    public function __construct(
        public array $destroyedAttackerIds,
        public array $destroyedBlockerIds,
        public array $castleDamageByAttacker,
        public int $totalCastleDamage,
        public array $attackerDestructionChoices = [],
    ) {}

    /** @return array<string,mixed> */
    public function toArray(): array
    {
        return array_merge([
            'destroyed_attacker_ids' => $this->destroyedAttackerIds,
            'destroyed_blocker_ids' => $this->destroyedBlockerIds,
            'castle_damage_by_attacker' => $this->castleDamageByAttacker,
            'total_castle_damage' => $this->totalCastleDamage,
        ], $this->attackerDestructionChoices === [] ? [] : [
            'attacker_destruction_choices' => $this->attackerDestructionChoices,
        ]);
    }
}
