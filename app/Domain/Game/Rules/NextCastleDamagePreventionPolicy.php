<?php

namespace App\Domain\Game\Rules;

final class NextCastleDamagePreventionPolicy
{
    /**
     * "Preven todo el daño que fueras a recibir este turno" (Descanso de los
     * Dioses): a diferencia de `castle_damage` (que sólo cubre el daño de
     * combate y se gasta por usos), cubre también el daño Directo (`BOTAR`),
     * sin límite de usos mientras dure.
     */
    public const ALL_CASTLE_DAMAGE = 'all_castle_damage';

    /** Nenia Dea ("no recibes daño del Aliado que bloquea este turno"): sin usos, por fuente. */
    public const DAMAGE_FROM_INSTANCE = 'damage_from_instance';

    /**
     * Prevención por fuente vigente: todas las fuentes del daño están cubiertas para ese jugador.
     *
     * @param  array<string, mixed>  $state
     * @param  list<string>  $sourceInstanceIds
     */
    public function preventsDamageFromSources(array $state, string $playerId, array $sourceInstanceIds): bool
    {
        if ($sourceInstanceIds === []) {
            return false;
        }
        $covered = [];
        foreach ((array) ($state['damage_preventions'] ?? []) as $prevention) {
            if (($prevention['kind'] ?? null) === self::DAMAGE_FROM_INSTANCE
                && (string) ($prevention['player_id'] ?? '') === $playerId) {
                $covered[] = (string) ($prevention['from_instance_id'] ?? '');
            }
        }

        return array_diff(array_map('strval', $sourceInstanceIds), $covered) === [];
    }

    /**
     * ¿Hay una prevención vigente de todo el daño al Castillo de este jugador?
     * No se consume: dura hasta su expiración.
     *
     * @param  array<string,mixed>  $state
     */
    public function preventsAllDamage(array $state, string $playerId): bool
    {
        foreach ((array) ($state['damage_preventions'] ?? []) as $prevention) {
            if (($prevention['kind'] ?? null) === self::ALL_CASTLE_DAMAGE
                && (string) ($prevention['player_id'] ?? '') === $playerId) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string,mixed>  $state
     * @return array{state:array<string,mixed>,prevention_id:?string}
     */
    public function consume(array $state, string $defendingPlayerId): array
    {
        $preventions = array_values((array) ($state['damage_preventions'] ?? []));
        foreach ($preventions as $index => $prevention) {
            $remainingUses = array_key_exists('remaining_uses', $prevention)
                ? $prevention['remaining_uses']
                : 0;
            if (! in_array(($prevention['kind'] ?? null), ['combat_damage', 'castle_damage', self::ALL_CASTLE_DAMAGE], true)
                || (string) ($prevention['player_id'] ?? '') !== $defendingPlayerId
                || ($remainingUses !== null && (int) $remainingUses < 1)) {
                continue;
            }

            $id = (string) ($prevention['id'] ?? '');
            if ($remainingUses === null) {
                return ['state' => $state, 'prevention_id' => $id !== '' ? $id : null];
            }
            $remaining = (int) $remainingUses - 1;
            if ($remaining === 0) {
                unset($preventions[$index]);
            } else {
                $preventions[$index]['remaining_uses'] = $remaining;
            }
            $state['damage_preventions'] = array_values($preventions);

            return ['state' => $state, 'prevention_id' => $id !== '' ? $id : null];
        }

        return ['state' => $state, 'prevention_id' => null];
    }
}
