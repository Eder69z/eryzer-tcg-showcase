<?php

namespace App\Domain\Game\Rules;

/**
 * Flujo Temporal ("Sólo puedes jugar un *Flujo Temporal* por turno"): Nombres de las
 * cartas que cada jugador jugó en el turno actual. Cuenta desde el paso C de DAR FX 6.1
 * (p.18): una jugada sin pagar su coste o Anulada después también es jugada. Una carta
 * puesta en juego no se juega (DAR FX 6.3) y la copia de Legado de Fantina juega Legado,
 * no la carta copiada: ninguna pasa por aquí. La palabra en cursiva concuerda por
 * `CONCORDANCIA_NOMBRE` (DAR FX 4.9 p.16).
 */
final class NamedPlaysThisTurn
{
    public const KEY = 'named_plays_this_turn';

    /**
     * @param  array<string, mixed>  $state
     */
    public static function record(array &$state, string $playerId, string $cardName, string $cardType = '', string $instanceId = ''): void
    {
        $turn = (int) ($state['turn_number'] ?? 1);
        $played = (array) ($state[self::KEY] ?? []);
        if ((int) ($played['turn'] ?? 0) !== $turn) {
            $played = ['turn' => $turn];
        }
        $played['players'][$playerId][] = $cardName;
        // Keshalyi IMP ("si jugaste otro Aliado"): tipo e instancia de cada jugada.
        if ($cardType !== '') {
            $played['cards'][$playerId][] = ['type' => self::normalizeType($cardType), 'instance_id' => $instanceId];
        }
        $state[self::KEY] = $played;
    }

    /**
     * Keshalyi IMP ("En la Fase Final, si jugaste otro Aliado"): si ese jugador jugó este
     * turno una carta de ese tipo que no sea la instancia `$exceptInstanceId`.
     *
     * @param  array<string, mixed>  $state
     */
    public static function playedOtherOfTypeThisTurn(array $state, string $playerId, string $cardType, string $exceptInstanceId = ''): bool
    {
        $played = (array) ($state[self::KEY] ?? []);
        if ((int) ($played['turn'] ?? 0) !== (int) ($state['turn_number'] ?? 1)) {
            return false;
        }
        $wanted = self::normalizeType($cardType);
        foreach ((array) ($played['cards'][$playerId] ?? []) as $card) {
            if (str_contains((string) ($card['type'] ?? ''), $wanted)
                && ($exceptInstanceId === '' || (string) ($card['instance_id'] ?? '') !== $exceptInstanceId)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Instancias de un tipo que ese jugador jugó este turno (sin `$exceptInstanceId`). Crono Diamante
     * (ADR-2269) filtra después por coste impreso.
     *
     * @param  array<string, mixed>  $state
     * @return list<string>
     */
    public static function playedInstanceIdsOfTypeThisTurn(array $state, string $playerId, string $cardType, string $exceptInstanceId = ''): array
    {
        $played = (array) ($state[self::KEY] ?? []);
        if ((int) ($played['turn'] ?? 0) !== (int) ($state['turn_number'] ?? 1)) {
            return [];
        }
        $wanted = self::normalizeType($cardType);
        $ids = [];
        foreach ((array) ($played['cards'][$playerId] ?? []) as $card) {
            $id = (string) ($card['instance_id'] ?? '');
            if ($id !== '' && $id !== $exceptInstanceId && str_contains((string) ($card['type'] ?? ''), $wanted)) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    private static function normalizeType(string $type): string
    {
        return strtr(mb_strtolower(trim($type)), ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u']);
    }

    /**
     * Si ese jugador ya jugó este turno una carta cuyo Nombre concuerda con `$word`.
     *
     * @param  array<string, mixed>  $state
     */
    public static function playedThisTurn(array $state, string $playerId, string $word): bool
    {
        $played = (array) ($state[self::KEY] ?? []);
        if ((int) ($played['turn'] ?? 0) !== (int) ($state['turn_number'] ?? 1)) {
            return false;
        }
        foreach ((array) ($played['players'][$playerId] ?? []) as $name) {
            if (CatalogCastleSearchChoice::nameConcords((string) $name, $word)) {
                return true;
            }
        }

        return false;
    }
}
