<?php

namespace App\Domain\Game\Rules;

/**
 * `maximum_per_card_type` de una elección `multi_card` (Carlomagno: "hasta un
 * Aliado y/o hasta un Tótem"): ningún tipo de carta puede superar ese tope
 * entre las cartas elegidas. El tipo sale de la opción presentada
 * (`card_type`), la misma que el servidor ofreció como legal.
 */
final class ChoicePerCardTypeLimit
{
    /**
     * @param  array<int, array<string, mixed>>  $allowed
     * @param  list<string>  $values
     */
    public static function exceeded(array $allowed, array $values, int $maximum): bool
    {
        $typeById = [];
        foreach ($allowed as $option) {
            $id = (string) ($option['value'] ?? $option['instance_id'] ?? '');
            $typeById[$id] = mb_strtolower((string) ($option['card_type'] ?? ''));
        }
        $counts = array_count_values(array_map(
            static fn (string $value): string => $typeById[$value] ?? '',
            $values,
        ));

        return $counts !== [] && max($counts) > $maximum;
    }

    /**
     * `maximum_gold` / `maximum_non_gold` (Dragón Devastador: "hasta un Oro … y
     * hasta dos cartas que no sean Oro"): tope de Oros y tope del resto, con el
     * tipo de la opción presentada. Un tope ausente no limita.
     *
     * @param  array<int, array<string, mixed>>  $allowed
     * @param  list<string>  $values
     */
    public static function goldSplitExceeded(array $allowed, array $values, ?int $maximumGold, ?int $maximumNonGold): bool
    {
        $goldIds = [];
        foreach ($allowed as $option) {
            if (mb_strtolower((string) ($option['card_type'] ?? '')) === 'oro') {
                $goldIds[] = (string) ($option['value'] ?? $option['instance_id'] ?? '');
            }
        }
        $gold = count(array_intersect($values, $goldIds));

        return ($maximumGold !== null && $gold > $maximumGold)
            || ($maximumNonGold !== null && count($values) - $gold > $maximumNonGold);
    }
}
