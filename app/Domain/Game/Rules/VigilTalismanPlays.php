<?php

namespace App\Domain\Game\Rules;

/**
 * Merlín Ambrosius ("El primer Talismán que juegues en tu Vigilia cuesta un Oro"):
 * cuántos Talismanes jugó cada jugador en su propia Vigilia del turno actual. Cuenta
 * el primero aunque Merlín no estuviera en juego, también jugado como respuesta, sin
 * pagar su coste o Anulado después (paso C de DAR FX 6.1, p.17-18). Un Talismán
 * jugado fuera de la Vigilia de su controlador (Guerra de Talismanes, turno rival)
 * no cuenta. Mismo molde que `WeaponPlaysThisTurn`.
 */
final class VigilTalismanPlays
{
    public const KEY = 'vigil_talismans_played';

    /**
     * Suma la jugada si es un Talismán jugado en la Vigilia de su controlador.
     *
     * @param  array<string, mixed>  $state
     */
    public static function record(array &$state, string $playerId, string $cardType): void
    {
        if (! self::isTalisman($cardType) || ! self::inOwnVigil($state, $playerId)) {
            return;
        }
        $played = self::current($state);
        $played['players'][$playerId] = (int) ($played['players'][$playerId] ?? 0) + 1;
        $state[self::KEY] = $played;
    }

    /**
     * ¿El próximo Talismán que juegue este jugador sería el primero de su Vigilia?
     *
     * @param  array<string, mixed>  $state
     */
    public static function nextIsFirst(array $state, string $playerId): bool
    {
        return self::inOwnVigil($state, $playerId)
            && (int) (self::current($state)['players'][$playerId] ?? 0) === 0;
    }

    public static function isTalisman(string $cardType): bool
    {
        return strtr(mb_strtolower(trim($cardType)), ['á' => 'a']) === 'talisman';
    }

    /** @param  array<string, mixed>  $state */
    private static function inOwnVigil(array $state, string $playerId): bool
    {
        return $playerId !== ''
            && ($state['phase_code'] ?? null) === 'vigilia'
            && (string) ($state['active_player_id'] ?? '') === $playerId;
    }

    /**
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    private static function current(array $state): array
    {
        $turn = (int) ($state['turn_number'] ?? 1);
        $played = (array) ($state[self::KEY] ?? []);

        return (int) ($played['turn'] ?? 0) === $turn ? $played : ['turn' => $turn];
    }
}
