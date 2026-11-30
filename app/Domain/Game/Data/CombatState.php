<?php

namespace App\Domain\Game\Data;

use App\Domain\Game\Enums\CombatStep;
use App\Domain\Game\Rules\RuleKnowledgeStatus;
use DomainException;

final readonly class CombatState
{
    /** @param array<string,mixed> $state */
    public static function fromArray(array $state): self
    {
        return new self(
            CombatStep::from((string) ($state['step'] ?? '')),
            (string) ($state['attacking_player_id'] ?? ''),
            (string) ($state['defending_player_id'] ?? ''),
            array_values(array_map('strval', (array) ($state['attacker_ids'] ?? []))),
            array_map('strval', (array) ($state['blocker_id_by_attacker_id'] ?? [])),
            (bool) ($state['attack_cancelled'] ?? false),
        );
    }

    /**
     * @param  list<string>  $attackerIds
     * @param  array<string,string>  $blockerIdByAttackerId
     */
    public function __construct(
        public CombatStep $step,
        public string $attackingPlayerId,
        public string $defendingPlayerId,
        public array $attackerIds,
        public array $blockerIdByAttackerId = [],
        public bool $attackCancelled = false,
    ) {
        if ($attackingPlayerId === '' || $defendingPlayerId === '' || $attackingPlayerId === $defendingPlayerId) {
            throw new DomainException('INVALID_COMBAT_PLAYERS');
        }
        if ($attackerIds === [] || count($attackerIds) !== count(array_unique($attackerIds))) {
            throw new DomainException('INVALID_COMBAT_ATTACKERS');
        }
        if (array_diff(array_keys($blockerIdByAttackerId), $attackerIds) !== []) {
            throw new DomainException('INVALID_COMBAT_BLOCK_TARGET');
        }
        // Un mismo bloqueador puede repetirse (Benkei): quién puede hacerlo lo
        // decide `BlockAssignmentValidator`, que conoce las habilidades.
    }

    /** @param array<string,string> $blockerIdByAttackerId */
    public function withDeclaredBlockers(array $blockerIdByAttackerId): self
    {
        $this->assertStep(CombatStep::DeclareBlockers);

        return new self(
            CombatStep::ResolveBlockDeclarationTriggers,
            $this->attackingPlayerId,
            $this->defendingPlayerId,
            $this->attackerIds,
            $blockerIdByAttackerId,
            $this->attackCancelled,
        );
    }

    public function afterBlockDeclarationTriggers(): self
    {
        $this->assertStep(CombatStep::ResolveBlockDeclarationTriggers);

        return $this->atStep(CombatStep::TalismanWar);
    }

    public function afterTalismanWar(): self
    {
        $this->assertStep(CombatStep::TalismanWar);

        return $this->atStep(CombatStep::DamageAssignment);
    }

    public function cancelAttack(AttackCancellationPolicy $policy): self
    {
        $this->assertStep(CombatStep::TalismanWar);
        if ($policy->status !== RuleKnowledgeStatus::Verified
            || $policy->endsTalismanWar === null) {
            throw new DomainException('ATTACK_CANCELLATION_UNVERIFIED');
        }

        return new self(
            $policy->endsTalismanWar ? CombatStep::DamageAssignment : $this->step,
            $this->attackingPlayerId,
            $this->defendingPlayerId,
            $this->attackerIds,
            $this->blockerIdByAttackerId,
            true,
        );
    }

    /** @return array<string,mixed> */
    public function toArray(): array
    {
        return [
            'step' => $this->step->value,
            'attacking_player_id' => $this->attackingPlayerId,
            'defending_player_id' => $this->defendingPlayerId,
            'attacker_ids' => $this->attackerIds,
            'blocker_id_by_attacker_id' => $this->blockerIdByAttackerId,
            'attack_cancelled' => $this->attackCancelled,
        ];
    }

    private function atStep(CombatStep $step): self
    {
        return new self(
            $step,
            $this->attackingPlayerId,
            $this->defendingPlayerId,
            $this->attackerIds,
            $this->blockerIdByAttackerId,
            $this->attackCancelled,
        );
    }

    private function assertStep(CombatStep $expected): void
    {
        if ($this->step !== $expected) {
            throw new DomainException('INVALID_COMBAT_STEP');
        }
    }
}
