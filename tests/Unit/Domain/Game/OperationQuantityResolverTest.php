<?php

namespace Tests\Unit\Domain\Game;

use App\Domain\Game\Rules\OperationQuantityResolver;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class OperationQuantityResolverTest extends TestCase
{
    public function test_operation_applies_the_largest_available_quantity_without_inventing_cards(): void
    {
        $partial = (new OperationQuantityResolver)->asMuchAsPossible(3, 2);
        $complete = (new OperationQuantityResolver)->asMuchAsPossible(3, 5);

        self::assertSame(2, $partial->applied);
        self::assertFalse($partial->complete);
        self::assertSame(3, $complete->applied);
        self::assertTrue($complete->complete);
    }

    public function test_negative_quantities_are_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new OperationQuantityResolver)->asMuchAsPossible(1, -1);
    }
}
