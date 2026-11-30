<?php

namespace App\Domain\Game\Rules;

/**
 * Aliados que el estado registra como atacantes declarados (DAR FX 2.1.4 p.4)
 * o bloqueadores (DAR FX 8.5 p.27) de la Batalla Mitológica en curso. Un
 * ataque Cancelado ya sale de `declared_attackers` y su bloqueo de
 * `blocker_id_by_attacker_id`. Quien llama comprueba la zona real de cada
 * carta: un atacante sigue en la Línea de Ataque y un bloqueador en la de
 * Defensa. Anillo de Tierra ("un Aliado atacante o bloqueador").
 */
final class CombatParticipantIds
{
    /**
     * @param  array<string,mixed>  $state
     * @return array{attackers:list<string>,blockers:list<string>}
     */
    public static function fromState(array $state): array
    {
        $attackers = array_values(array_unique(array_map('strval', (array) ($state['declared_attackers'] ?? []))));
        $blockers = [];
        foreach ((array) ($state['blocker_id_by_attacker_id'] ?? []) as $attackerId => $blockerId) {
            if (in_array((string) $attackerId, $attackers, true)) {
                $blockers[] = (string) $blockerId;
            }
        }

        return ['attackers' => $attackers, 'blockers' => array_values(array_unique($blockers))];
    }

    /**
     * Veneno de Cazador ("un Aliado Bloqueador o Bloqueado"): los bloqueadores declarados y
     * los atacantes que tienen un bloqueador asignado.
     *
     * @param  array<string,mixed>  $state
     * @return list<string>
     */
    public static function blockersAndBlocked(array $state): array
    {
        $attackers = self::fromState($state)['attackers'];
        $ids = [];
        foreach ((array) ($state['blocker_id_by_attacker_id'] ?? []) as $attackerId => $blockerId) {
            if (in_array((string) $attackerId, $attackers, true)) {
                $ids[] = (string) $attackerId;
                $ids[] = (string) $blockerId;
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * Birgha ("un Aliado que esté bloqueando o haya sido bloqueado por el portador"): el
     * bloqueador de ese atacante y los atacantes que ese Aliado bloquea.
     *
     * @param  array<string,mixed>  $state
     * @return list<string>
     */
    public static function pairedWith(array $state, string $allyId): array
    {
        $attackers = self::fromState($state)['attackers'];
        $ids = [];
        foreach ((array) ($state['blocker_id_by_attacker_id'] ?? []) as $attackerId => $blockerId) {
            if (! in_array((string) $attackerId, $attackers, true)) {
                continue;
            }
            if ((string) $attackerId === $allyId) {
                $ids[] = (string) $blockerId;
            }
            if ((string) $blockerId === $allyId) {
                $ids[] = (string) $attackerId;
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * @param  array<string,mixed>  $state
     */
    public static function includes(array $state, string $instanceId, string $zoneCode): bool
    {
        $participants = self::fromState($state);

        return ($zoneCode === 'attack_line' && in_array($instanceId, $participants['attackers'], true))
            || ($zoneCode === 'defense_line' && in_array($instanceId, $participants['blockers'], true));
    }
}
