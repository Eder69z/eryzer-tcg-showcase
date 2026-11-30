<?php

namespace App\Domain\Game\Rules;

use DomainException;

final class CardPlayMethodPolicy
{
    /** @param array<string, mixed> $profile */
    public function assertAllowed(array $profile, bool $playedWithoutPayingPrintedCost): void
    {
        if ($playedWithoutPayingPrintedCost
            && ($profile['cannot_be_played_without_paying_cost'] ?? false) === true) {
            throw new DomainException('La carta no puede ser jugada sin pagar su coste.');
        }
    }
}
