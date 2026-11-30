<?php

namespace App\Domain\Game\Rules;

use App\Domain\Game\Data\CostSnapshot;
use InvalidArgumentException;

final class CostEngine
{
    /**
     * Positive amounts increase the printed cost and negative amounts reduce it.
     * Additional costs remain separate because they are not Gold-cost modifiers.
     *
     * @param  list<array{id?:string|null,amount:int,source?:array<string,mixed>}>  $modifiers
     * @param  list<array<string,mixed>>  $additionalCosts
     */
    public function quote(
        int $printedGold,
        array $modifiers,
        int $minimumGold,
        array $additionalCosts = [],
    ): CostSnapshot {
        if ($printedGold < 0 || $minimumGold < 0) {
            throw new InvalidArgumentException('Gold costs cannot be negative.');
        }

        $unclamped = $printedGold;
        foreach ($modifiers as $modifier) {
            $unclamped += (int) $modifier['amount'];
        }
        $effective = max($minimumGold, $unclamped);
        $applied = array_map(static function (array $modifier): array {
            $requested = (int) $modifier['amount'];

            return [
                'id' => isset($modifier['id']) ? (string) $modifier['id'] : null,
                'requested_amount' => $requested,
                'applied_amount' => $requested,
                'source' => (array) ($modifier['source'] ?? []),
            ];
        }, $modifiers);

        $floorAdjustment = $effective - $unclamped;
        for ($index = count($applied) - 1; $index >= 0 && $floorAdjustment > 0; $index--) {
            if ($applied[$index]['applied_amount'] >= 0) {
                continue;
            }
            $ignoredReduction = min(-$applied[$index]['applied_amount'], $floorAdjustment);
            $applied[$index]['applied_amount'] += $ignoredReduction;
            $floorAdjustment -= $ignoredReduction;
        }

        return new CostSnapshot(
            $printedGold,
            $effective,
            $minimumGold,
            $applied,
            array_values($additionalCosts),
        );
    }
}
