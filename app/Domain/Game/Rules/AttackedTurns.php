<?php

namespace App\Domain\Game\Rules;

/**
 * Turnos en que cada jugador declaró atacantes (ADR-2317; Cuervo Nocturno: «Si atacaste en tu turno anterior»).
 * Se guarda en `state.attacked_turns[<player_id>]` (los últimos cuatro), al declarar el ataque.
 */
final class AttackedTurns
{
    public const KEY = 'attacked_turns';

    /** @param array<string, mixed> $state */
    public static function record(array &$state, string|int $playerId): void
    {
        $turn = (int) ($state['turn_number'] ?? 0);
        $turns = array_map('intval', (array) ($state[self::KEY][(string) $playerId] ?? []));
        if (! in_array($turn, $turns, true)) {
            $turns[] = $turn;
        }
        $state[self::KEY][(string) $playerId] = array_slice($turns, -4);
    }

    /**
     * ¿Atacó en su turno anterior? En su propio turno es el turno T-2; en el turno rival, el T-1
     * (los turnos se alternan).
     *
     * @param  array<string, mixed>  $state
     */
    public static function attackedInPreviousOwnTurn(array $state, string|int $playerId): bool
    {
        $turn = (int) ($state['turn_number'] ?? 0);
        $previous = (string) ($state['active_player_id'] ?? '') === (string) $playerId ? $turn - 2 : $turn - 1;

        return $previous > 0 && in_array($previous, array_map('intval', (array) ($state[self::KEY][(string) $playerId] ?? [])), true);
    }
}
