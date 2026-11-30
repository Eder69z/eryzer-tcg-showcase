<?php

namespace App\Domain\Game\Rules;

/**
 * Coste adicional "Desterrar las primeras N cartas de tu Castillo para jugar"
 * que impone una continua rival (Arco de Marduk). No modifica el coste de Oro
 * y se paga entero o no se juega (DAR FX agosto-2025, 8.9 pp.27-28 y 8.21
 * p.30); también al jugar sin pagar su coste. Las reglas llegan en
 * `$context['opponent_play_banish_rules']` desde
 * `ImperioContinuousEffectService::opponentPlayBanishRules()`.
 */
final class PlayBanishCost
{
    /**
     * @param  array<string, mixed>  $card  `card_type` y `cost` impreso
     * @param  array<string, mixed>  $context
     */
    public static function count(array $card, array $context): int
    {
        $printed = $card['printed_cost'] ?? $card['cost'] ?? null;
        if (! is_numeric($printed)) {
            return 0;
        }
        $type = self::normalize((string) ($card['card_type'] ?? ''));
        $total = 0;
        foreach ((array) ($context['opponent_play_banish_rules'] ?? []) as $rule) {
            $types = array_map(fn (mixed $value): string => self::normalize((string) $value), (array) ($rule['card_types'] ?? []));
            if (in_array($type, $types, true) && (int) $printed <= (int) ($rule['maximum_printed_cost'] ?? PHP_INT_MAX)) {
                $total += max(0, (int) ($rule['count'] ?? 0));
            }
        }

        return $total;
    }

    /**
     * El Castillo de quien juega no alcanza para este coste más `$alsoFromCastle`
     * cartas que la misma jugada saca de su tope (Okuninushi, Flechazo Mortal).
     *
     * @param  array<string, mixed>  $card
     * @param  array<string, mixed>  $context
     */
    public static function blocked(array $card, array $context, int $alsoFromCastle = 0): bool
    {
        $count = self::count($card, $context);

        return $count > 0 && (int) ($context['controller_castle_count'] ?? 0) < $count + max(0, $alsoFromCastle);
    }

    private static function normalize(string $value): string
    {
        return str_replace(['á', 'é', 'í', 'ó', 'ú'], ['a', 'e', 'i', 'o', 'u'], mb_strtolower(trim($value)));
    }
}
