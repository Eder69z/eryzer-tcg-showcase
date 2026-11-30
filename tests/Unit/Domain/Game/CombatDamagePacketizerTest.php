<?php

namespace Tests\Unit\Domain\Game;

use App\Domain\Game\Data\CombatAssignmentResult;
use App\Domain\Game\Enums\DamageDestination;
use App\Domain\Game\Enums\GameFormat;
use App\Domain\Game\Rules\CombatDamagePacketizer;
use PHPUnit\Framework\TestCase;

final class CombatDamagePacketizerTest extends TestCase
{
    public function test_imperio_combines_all_attackers_into_one_damage_total(): void
    {
        $packets = (new CombatDamagePacketizer)->packetize($this->combatResult(), GameFormat::Imperio, 'event');

        self::assertCount(1, $packets);
        self::assertSame(['attacker-a', 'attacker-b'], $packets[0]->sourceInstanceIds);
        self::assertSame(5, $packets[0]->amount);
    }

    public function test_furia_keeps_attacker_packets_separate_for_banishment_replacements(): void
    {
        $packets = (new CombatDamagePacketizer)->packetize($this->combatResult(), GameFormat::FuriaExtendido, 'event');
        $replaced = $packets[1]->withDestination(DamageDestination::Banishment, 'replacement-card');

        self::assertCount(2, $packets);
        self::assertSame([2, 3], array_map(static fn ($packet): int => $packet->amount, $packets));
        self::assertSame(DamageDestination::Banishment, $replaced->destination);
        self::assertSame('replacement-card', $replaced->replacementSourceInstanceId);
    }

    public function test_zero_damage_produces_no_packet_or_fake_event(): void
    {
        $result = new CombatAssignmentResult(['a'], ['b'], ['a' => 0], 0);

        self::assertSame([], (new CombatDamagePacketizer)->packetize($result, GameFormat::Imperio, 'event'));
    }

    private function combatResult(): CombatAssignmentResult
    {
        return new CombatAssignmentResult([], [], ['attacker-a' => 2, 'attacker-b' => 3, 'attacker-c' => 0], 5);
    }
}
