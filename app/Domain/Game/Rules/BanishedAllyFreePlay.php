<?php

namespace App\Domain\Game\Rules;

/**
 * Dragón Fomoriano ("puedes jugar un Aliado Dragón de tu Destierro de coste 3
 * o menos, sin pagar su Coste"): qué carta del propio Destierro es Objetivo
 * válido (DAR FX 6.4). Lo usan el tablero al ofrecer la habilidad, la
 * activación y la resolución, que la revalida. Una copia Errante de algo que
 * su jugador ya controla no se puede jugar desde ninguna zona (Eder
 * 2026-10-20, `DOC/KEYWORDS_CARTAS.md`).
 */
final class BanishedAllyFreePlay
{
    public function __construct(private readonly CardPlayCatalog $plays) {}

    /**
     * @param  array<string, mixed>  $card  `card_type`, `cost`, `race`, `master_slug`
     * @param  array<string, mixed>  $ability  entrada de `CardAbilityCatalog`
     * @param  list<string>  $controlledMasterSlugs  cartas que el jugador controla en juego
     */
    public function eligible(array $card, array $ability, array $controlledMasterSlugs): bool
    {
        if (! str_contains($this->normalize((string) ($card['card_type'] ?? '')), 'aliado')) {
            return false;
        }
        $race = (string) ($ability['banished_ally_race'] ?? '');
        if ($race !== '' && $this->normalize((string) ($card['race'] ?? '')) !== $this->normalize($race)) {
            return false;
        }
        $maxCost = $ability['banished_ally_max_cost'] ?? null;
        $cost = $card['cost'] ?? null;
        if ($maxCost !== null && ($cost === null || (int) $cost > (int) $maxCost)) {
            return false;
        }

        return ! $this->plays->controlLimitReached(
            (string) ($card['master_slug'] ?? ''),
            array_map('strval', $controlledMasterSlugs),
        );
    }

    private function normalize(string $value): string
    {
        return strtr(mb_strtolower(trim($value)), ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u']);
    }
}
