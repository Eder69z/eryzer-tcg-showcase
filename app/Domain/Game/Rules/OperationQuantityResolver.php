<?php

namespace App\Domain\Game\Rules;

use App\Domain\Game\Data\OperationResolution;
use InvalidArgumentException;

final class OperationQuantityResolver
{
    /**
     * Applies the documented "en medida de lo posible" quantity rule. This
     * does not decide whether lost targets remain legal at resolution.
     */
    public function asMuchAsPossible(int $requested, int $available): OperationResolution
    {
        if ($requested < 0 || $available < 0) {
            throw new InvalidArgumentException('Operation quantities cannot be negative.');
        }

        $applied = min($requested, $available);

        return new OperationResolution(
            requested: $requested,
            available: $available,
            applied: $applied,
            complete: $applied === $requested,
        );
    }
}
