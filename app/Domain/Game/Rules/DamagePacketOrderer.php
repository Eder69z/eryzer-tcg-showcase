<?php

namespace App\Domain\Game\Rules;

use App\Domain\Game\Data\CombatDamagePacket;
use App\Domain\Game\Enums\DamageDestination;
use App\Domain\Game\Enums\GameFormat;
use InvalidArgumentException;

final class DamagePacketOrderer
{
    /** @param list<CombatDamagePacket> $packets
     * @return list<CombatDamagePacket>
     */
    public function order(array $packets, GameFormat $format): array
    {
        foreach ($packets as $packet) {
            if (! $packet instanceof CombatDamagePacket) {
                throw new InvalidArgumentException('Invalid combat damage packet.');
            }
        }
        if ($format === GameFormat::Imperio) {
            return $packets;
        }

        usort($packets, static function (CombatDamagePacket $left, CombatDamagePacket $right): int {
            $priority = static fn (CombatDamagePacket $packet): int => match ($packet->destination) {
                DamageDestination::Banishment => 0,
                DamageDestination::Cemetery => 1,
            };

            return [$priority($left), $left->id] <=> [$priority($right), $right->id];
        });

        return $packets;
    }
}
