<?php

namespace App\Domain\Game\Rules;

use App\Domain\Game\Data\CombatAssignmentResult;
use InvalidArgumentException;

final class CombatDamageCalculator
{
    /**
     * Calculates only the documented force-comparison baseline. Replacements,
     * prevention and destruction immunity belong to later pipeline windows.
     *
     * @param  list<array{id:string,force:int}>  $attackers
     * @param  array<string,array{id:string,force:int}>  $blockerByAttackerId
     * @param  array<string,int>  $damageMultiplierByAttackerId  Aplicado sólo al
     *                                                           daño final que llega al castillo (ej. "Trono de Conocimiento"), nunca a
     *                                                           la comparación de fuerzas que decide destrucción.
     * @param  int  $castleDamageReductionPerAttacker  Tenochtitlan: se resta a cada Aliado que
     *                                                 daña el Castillo, después del multiplicador.
     * @param  list<string>  $castleShieldingBlockerIds  Benkei: los atacantes que bloquea no dañan el Castillo.
     */
    public function calculate(
        array $attackers,
        array $blockerByAttackerId,
        array $damageMultiplierByAttackerId = [],
        int $castleDamageReductionPerAttacker = 0,
        array $castleShieldingBlockerIds = [],
    ): CombatAssignmentResult {
        $this->assertValidAssignments($attackers, $blockerByAttackerId);

        $destroyedAttackers = [];
        $destroyedBlockers = [];
        $damageByAttacker = [];
        $attackerChoices = [];
        $attackersByBlockerId = [];
        foreach ($attackers as $attacker) {
            if (isset($blockerByAttackerId[$attacker['id']])) {
                $attackersByBlockerId[$blockerByAttackerId[$attacker['id']]['id']][] = $attacker;
            }
        }

        foreach ($attackers as $attacker) {
            $attackerId = $attacker['id'];
            $attackerForce = $attacker['force'];
            $blocker = $blockerByAttackerId[$attackerId] ?? null;

            if ($blocker === null) {
                $damageByAttacker[$attackerId] = $attackerForce;

                continue;
            }

            $group = $attackersByBlockerId[$blocker['id']];
            if (count($group) > 1) {
                // Un bloqueador ante varios atacantes (Benkei; fallo de juez según
                // Eder, 01-11-2026): se compara con la misma Fuerza ante cada uno,
                // muere si la Fuerza total bloqueada la iguala o supera, y sólo
                // muere UNO de los atacantes de Fuerza igual o menor, a elección
                // del defensor si hay más de uno.
                if ($group[0]['id'] === $attackerId) {
                    if (array_sum(array_column($group, 'force')) >= $blocker['force']) {
                        $destroyedBlockers[] = $blocker['id'];
                    }
                    $candidates = array_values(array_map(
                        static fn (array $member): string => $member['id'],
                        array_filter($group, static fn (array $member): bool => $member['force'] <= $blocker['force']),
                    ));
                    if (count($candidates) === 1) {
                        $destroyedAttackers[] = $candidates[0];
                    } elseif ($candidates !== []) {
                        $attackerChoices[$blocker['id']] = $candidates;
                    }
                }
                $damageByAttacker[$attackerId] = max(0, $attackerForce - $blocker['force']);

                continue;
            }

            $difference = $attackerForce - $blocker['force'];
            if ($difference > 0) {
                $destroyedBlockers[] = $blocker['id'];
                $damageByAttacker[$attackerId] = $difference;
            } elseif ($difference === 0) {
                $destroyedAttackers[] = $attackerId;
                $destroyedBlockers[] = $blocker['id'];
                $damageByAttacker[$attackerId] = 0;
            } else {
                $destroyedAttackers[] = $attackerId;
                $damageByAttacker[$attackerId] = 0;
            }
        }

        foreach ($blockerByAttackerId as $attackerId => $blocker) {
            if (isset($damageByAttacker[$attackerId]) && in_array($blocker['id'], $castleShieldingBlockerIds, true)) {
                $damageByAttacker[$attackerId] = 0;
            }
        }
        foreach ($damageMultiplierByAttackerId as $attackerId => $multiplier) {
            if (isset($damageByAttacker[$attackerId])) {
                $damageByAttacker[$attackerId] *= $multiplier;
            }
        }
        if ($castleDamageReductionPerAttacker > 0) {
            foreach ($damageByAttacker as $attackerId => $damage) {
                $damageByAttacker[$attackerId] = max(0, $damage - $castleDamageReductionPerAttacker);
            }
        }

        return new CombatAssignmentResult(
            destroyedAttackerIds: $destroyedAttackers,
            destroyedBlockerIds: $destroyedBlockers,
            castleDamageByAttacker: $damageByAttacker,
            totalCastleDamage: array_sum($damageByAttacker),
            attackerDestructionChoices: $attackerChoices,
        );
    }

    /**
     * @param  list<array{id:string,force:int}>  $attackers
     * @param  array<string,array{id:string,force:int}>  $blockerByAttackerId
     */
    private function assertValidAssignments(array $attackers, array $blockerByAttackerId): void
    {
        $attackerIds = array_column($attackers, 'id');
        if ($attackerIds === [] || count($attackerIds) !== count(array_unique($attackerIds))) {
            throw new InvalidArgumentException('Combat requires unique attackers.');
        }
        if (array_diff(array_keys($blockerByAttackerId), $attackerIds) !== []) {
            throw new InvalidArgumentException('A blocker cannot be assigned to an unknown attacker.');
        }

        foreach ($blockerByAttackerId as $blocker) {
            foreach ($blockerByAttackerId as $other) {
                if ($blocker['id'] === $other['id'] && $blocker['force'] !== $other['force']) {
                    throw new InvalidArgumentException('A repeated blocker must keep one force.');
                }
            }
        }

        foreach (array_merge($attackers, array_values($blockerByAttackerId)) as $combatant) {
            if (($combatant['id'] ?? '') === '' || ! isset($combatant['force']) || $combatant['force'] < 0) {
                throw new InvalidArgumentException('Combatants require an ID and non-negative effective force.');
            }
        }
    }
}
