<?php

namespace App\Domain\Game\Rules;

/**
 * Piso de las reducciones de coste por formato (ADR-2158, punto 1).
 *
 * Un modificador de coste puede declarar `reduction_kind`:
 * - `reduce` ("reduce su coste en N"): cambia el coste de la carta y se detiene en
 *   `minimum_cost` si la carta lo dice ("hasta un mínimo de 0", Ignis Desatado) o, si
 *   no dice nada, en `reduceMinimum` del formato. Imperio: 1 (DAR IMP abr-2026, 6.B1,
 *   p. 12, y glosario "Reducción de costes...", pp. 30-31). FX: 0 (DAR FX ago-2025, 6.1.3, p. 19).
 * - `costs_less` ("cuesta N Oros menos", Aaru): no cambia el coste; resta Oros a pagar
 *   después del cálculo anterior y sí llega a `costsLessMinimum` (0) aunque no lo diga
 *   (DAR IMP 6.B2, p. 12).
 *
 * Los modificadores sin `reduction_kind` (todo el catálogo FX actual) conservan su
 * piso histórico: 1, o 0 con `allows_zero_cost`. Así FX no cambia.
 */
final readonly class CostReductionFloorPolicy
{
    public function __construct(
        public int $reduceMinimum,
        public int $costsLessMinimum = 0,
    ) {}

    /** @param array<string, mixed> $modifier */
    public function isCostsLess(array $modifier): bool
    {
        return ($modifier['reduction_kind'] ?? null) === 'costs_less';
    }

    /**
     * Piso que impone un modificador `reduce`, nunca por encima del coste base: una
     * carta de coste impreso 0 no pasa a costar 1. `null` para los modificadores sin
     * `reduction_kind`, que siguen la regla histórica del consumidor.
     *
     * @param  array<string, mixed>  $modifier
     */
    public function floorFor(array $modifier, int $baseCost): ?int
    {
        if (($modifier['reduction_kind'] ?? null) !== 'reduce') {
            return null;
        }
        $minimum = isset($modifier['minimum_cost']) ? max(0, (int) $modifier['minimum_cost']) : $this->reduceMinimum;

        return min($baseCost, $minimum);
    }
}
