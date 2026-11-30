<?php

namespace Tests\Unit\Domain\Game;

use App\Domain\Game\Data\CombatDamagePacket;
use App\Domain\Game\Data\DamageDestinationReplacement;
use App\Domain\Game\Enums\DamageDestination;
use App\Domain\Game\Rules\DamageDestinationReplacementResolver;
use DomainException;
use PHPUnit\Framework\TestCase;

final class DamageDestinationReplacementResolverTest extends TestCase
{
    public function test_replacement_changes_only_its_exact_packet_and_records_source(): void
    {
        $packets = [
            new CombatDamagePacket('a', ['ally-a'], 2),
            new CombatDamagePacket('b', ['ally-b'], 3),
        ];
        $replacement = new DamageDestinationReplacement('r1', 'b', DamageDestination::Banishment, 'ally-b');

        $result = (new DamageDestinationReplacementResolver)->apply($packets, [$replacement]);

        self::assertSame(DamageDestination::Cemetery, $result[0]->destination);
        self::assertSame(DamageDestination::Banishment, $result[1]->destination);
        self::assertSame('ally-b', $result[1]->replacementSourceInstanceId);
    }

    public function test_competing_replacements_fail_closed_until_controller_orders_them(): void
    {
        $packet = new CombatDamagePacket('a', ['ally-a'], 2);
        $one = new DamageDestinationReplacement('r1', 'a', DamageDestination::Banishment, 'source-1');
        $two = new DamageDestinationReplacement('r2', 'a', DamageDestination::Cemetery, 'source-2');

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('DAMAGE_REPLACEMENT_ORDER_REQUIRED');
        (new DamageDestinationReplacementResolver)->apply([$packet], [$one, $two]);
    }
}
