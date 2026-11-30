<?php

namespace App\Domain\Game\Rules;

/**
 * Nakano Takeko ("Cuando juegues la primera Arma cada turno"): cuántas Armas
 * jugó cada jugador en el turno actual. Cuenta la primera del turno aunque no
 * hubiera ninguna Nakano en juego al jugarla (Eder 2026-11-01), también jugada
 * sin pagar su coste o Anulada después (se considera jugada en el paso C de
 * DAR FX 6.1, p.17). Un Arma puesta en juego no se juega (DAR FX 6.3): no pasa por aquí.
 */
final class WeaponPlaysThisTurn
{
    public const KEY = 'weapons_played_this_turn';

    /**
     * Suma la jugada si es un Arma y devuelve si es la primera del turno de ese jugador.
     *
     * @param  array<string, mixed>  $state
     */
    public static function record(array &$state, string $playerId, string $cardType): bool
    {
        if (mb_strtolower(trim($cardType)) !== 'arma') {
            return false;
        }
        $turn = (int) ($state['turn_number'] ?? 1);
        $played = (array) ($state[self::KEY] ?? []);
        if ((int) ($played['turn'] ?? 0) !== $turn) {
            $played = ['turn' => $turn];
        }
        $count = (int) ($played['players'][$playerId] ?? 0);
        $played['players'][$playerId] = $count + 1;
        $state[self::KEY] = $played;

        return $count === 0;
    }
}
