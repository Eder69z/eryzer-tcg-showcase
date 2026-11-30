<?php

namespace App\Domain\Game\Rules;

/**
 * `ATACAR_SI_PUEDE` ("Tus Aliados deben atacar este turno si pueden", Procesión, Eder
 * 12-11-2026): obligación del jugador por el resto del turno, guardada en `temporary_effects`
 * como `must_attack_if_able` con `player_id`. Con algún Aliado que pueda atacar, la Batalla
 * Mitológica deja de ser opcional y se declaran todos los que pueden (`MatchAttackService`,
 * `MatchTurnService`).
 */
final class MustAttackIfAble
{
    public const KIND = 'must_attack_if_able';

    /** @param array<string, mixed> $state */
    public static function applies(array $state, string $playerId): bool
    {
        $turn = (int) ($state['turn_number'] ?? 0);
        foreach ((array) ($state['temporary_effects'] ?? []) as $effect) {
            if (is_array($effect)
                && ($effect['kind'] ?? null) === self::KIND
                && (string) ($effect['player_id'] ?? '') === $playerId
                && (int) ($effect['created_turn'] ?? -1) === $turn) {
                return true;
            }
        }

        return false;
    }

    public const ALLY_KIND = 'ally_must_attack_if_able';

    /**
     * Burla ("Un Aliado oponente debe atacar el próximo turno si puede"): obligación de un
     * solo Aliado en el turno `turn` del efecto.
     *
     * @param  array<string, mixed>  $state
     */
    public static function appliesToAlly(array $state, string $allyId): bool
    {
        $turn = (int) ($state['turn_number'] ?? 0);
        foreach ((array) ($state['temporary_effects'] ?? []) as $effect) {
            if (is_array($effect)
                && ($effect['kind'] ?? null) === self::ALLY_KIND
                && (string) ($effect['target_instance_id'] ?? '') === $allyId
                && (int) ($effect['turn'] ?? -1) === $turn) {
                return true;
            }
        }

        return false;
    }
}
