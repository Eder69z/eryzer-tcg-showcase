<?php

namespace App\Domain\Game\Rules;

/**
 * `ENTRO_EN_JUEGO_ESTE_TURNO` ("un Aliado que entró en juego bajo tu control
 * este turno", Maratón): lee `entered_play_turn`/`entered_play_controller_id`
 * de la carta. Esos campos también se reescriben al ganar el control (para que
 * pase por una Agrupación antes de atacar, DAR FX 3.1.2 p.8), pero ganar el
 * control no es entrar en juego (Eder 2026-10-30): esos caminos dejan además
 * `control_changed_turn` y la carta no cuenta ese turno.
 */
final class EnteredPlayThisTurn
{
    public const CONTROL_CHANGED_TURN_KEY = 'control_changed_turn';

    /** El controlador actual debe ser también quien la tuvo al entrar (Eder 2026-10-30). */
    public static function matches(array $metadata, string $controllerPlayerId, int $turn): bool
    {
        return isset($metadata['entered_play_turn'])
            && (int) $metadata['entered_play_turn'] === $turn
            && (string) ($metadata['entered_play_controller_id'] ?? '') === $controllerPlayerId
            && (int) ($metadata[self::CONTROL_CHANGED_TURN_KEY] ?? -1) !== $turn;
    }
}
