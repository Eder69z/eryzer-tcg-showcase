<?php

namespace Tests\Unit\Domain\Game;

use App\Domain\Game\Data\CombatDamagePacket;
use App\Domain\Game\Enums\DamageDestination;
use App\Domain\Game\Enums\GameFormat;
use App\Domain\Game\Rules\DamagePacketOrderer;
use PHPUnit\Framework\TestCase;

final class DamagePacketOrdererTest extends TestCase
{
    public function test_furia_applies_banishment_packets_before_normal_damage(): void
    {
        $normal = new CombatDamagePacket('normal', ['a'], 2);
        $banished = (new CombatDamagePacket('banished', ['b'], 3))
            ->withDestination(DamageDestination::Banishment, 'replacement');

        $ordered = (new DamagePacketOrderer)->order([$normal, $banished], GameFormat::FuriaExtendido);

        self::assertSame(['banished', 'normal'], array_map(static fn ($packet): string => $packet->id, $ordered));
    }

    public function test_imperio_preserves_the_single_aggregate_packet(): void
    {
        $packet = new CombatDamagePacket('aggregate', ['a', 'b'], 5);

        self::assertSame([$packet], (new DamagePacketOrderer)->order([$packet], GameFormat::Imperio));
    }
}
