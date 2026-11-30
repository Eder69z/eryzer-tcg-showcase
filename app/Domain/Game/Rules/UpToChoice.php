<?php

namespace App\Domain\Game\Rules;

/**
 * "Hasta N" en una elección del DSL (`"up_to": true`, ADR-2158, punto 2).
 *
 * El mínimo sale del ruleset (`FormatRuleSet::upToMinimumSelection()`): Imperio 0 ("puede
 * incluso elegir 0... se considera cumplido en un 100 %", DAR IMP abr-2026, glosario
 * "Hasta", p. 23); FX 1 (DAR FX ago-2025, 6.4, p. 20). Sólo baja el mínimo escrito en la
 * definición, nunca lo sube: las definiciones FX actuales (mínimo 1) no cambian.
 */
final class UpToChoice
{
    /**
     * @param  array<string, mixed>  $choice
     * @return array<string, mixed>
     */
    public static function normalize(array $choice, int $formatMinimum): array
    {
        if (($choice['up_to'] ?? false) !== true) {
            return $choice;
        }
        $authored = (int) ($choice['minimum'] ?? (($choice['optional'] ?? false) ? 0 : 1));
        if ($formatMinimum >= $authored) {
            return $choice;
        }
        $choice['minimum'] = max(0, $formatMinimum);
        if ($choice['minimum'] === 0) {
            $choice['optional'] = true;
            unset($choice['required_if_available']);
        }

        return $choice;
    }

    /**
     * @param  array<int, array<string, mixed>>  $choices
     * @return array<int, array<string, mixed>>
     */
    public static function normalizeAll(array $choices, int $formatMinimum): array
    {
        return array_map(static fn (array $choice): array => self::normalize($choice, $formatMinimum), $choices);
    }
}
