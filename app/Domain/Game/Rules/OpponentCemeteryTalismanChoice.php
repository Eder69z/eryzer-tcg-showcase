<?php

namespace App\Domain\Game\Rules;

/**
 * Objetivos de "jugar un Talismán del Cementerio oponente" (DAR FX 6.4): Brahma
 * y Kitsune lo juegan sin pagar su coste (fallo de Erre, Eder 03-11-2026).
 * `talisman_play_pays_cost` conserva soporte para permisos pagados; el tope
 * impreso de Kitsune sigue en `opponent_cemetery_talisman_max_cost`.
 * Las listas de jugables las calcula `MatchStatePresenter` con el estado vivo.
 */
final class OpponentCemeteryTalismanChoice
{
    /**
     * @param  array<string, mixed>  $ability
     * @param  array<int, string>  $freePlayableIds
     * @param  array<int, string>  $paidPlayableIds
     * @param  array<string, int>  $costs  coste impreso por instancia
     * @return list<string>
     */
    public static function candidateIds(array $ability, array $freePlayableIds, array $paidPlayableIds, array $costs): array
    {
        $ids = array_map('strval', (bool) ($ability['talisman_play_pays_cost'] ?? false) ? $paidPlayableIds : $freePlayableIds);
        $maxCost = $ability['opponent_cemetery_talisman_max_cost'] ?? null;
        if ($maxCost === null) {
            return array_values($ids);
        }

        return array_values(array_filter($ids, fn (string $id): bool => isset($costs[$id]) && (int) $costs[$id] <= (int) $maxCost));
    }
}
