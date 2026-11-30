<?php

namespace App\Domain\Game\Exceptions;

use RuntimeException;

final class StaleGameState extends RuntimeException
{
    public static function forVersions(int $expected, int $actual): self
    {
        return new self("Estado desactualizado: se esperaba la versión {$expected} y la actual es {$actual}.");
    }
}
