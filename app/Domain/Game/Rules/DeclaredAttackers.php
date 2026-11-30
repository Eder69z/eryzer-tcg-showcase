<?php

namespace App\Domain\Game\Rules;

use App\Domain\Game\Enums\CombatStep;

/**
 * "Aliado atacante" (Eder 2026-10-01): sigue entre los atacantes declarados
 * (`declared_attackers`, del que salen los cancelados o Desterrados) de un combate
 * aún en curso de su controlador. Sólo mira el estado: quien pregunta por una carta
 * en juego comprueba además que siga en la Línea de Ataque; quien registra una
 * destrucción lo pregunta antes de moverla (Carga de Caballería, "cuando un Aliado
 * atacante que controles sea Destruido").
 */
final class DeclaredAttackers
{
    /** @param array<string, mixed> $state */
    public static function includes(array $state, string $instanceId, string $controllerId): bool
    {
        $combat = (array) ($state['combat'] ?? []);
        if ((string) ($combat['step'] ?? CombatStep::Complete->value) === CombatStep::Complete->value
            || ($combat['attack_cancelled'] ?? false)
            || (string) ($combat['attacking_player_id'] ?? '') !== $controllerId) {
            return false;
        }

        return in_array($instanceId, array_map('strval', (array) ($state['declared_attackers'] ?? [])), true);
    }
}
