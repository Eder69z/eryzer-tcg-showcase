<?php

namespace App\Domain\Game\Rules;

use App\Domain\Game\Data\CombatAssignmentResult;
use App\Domain\Game\Data\CombatDamagePacket;
use App\Domain\Game\Enums\GameFormat;

final class CombatDamagePacketizer
{
    /** @return list<CombatDamagePacket> */
    public function packetize(CombatAssignmentResult $result, GameFormat $format, string $eventId): array
    {
        if ($result->totalCastleDamage === 0) {
            return [];
        }

        $sources = array_keys(array_filter(
            $result->castleDamageByAttacker,
            static fn (int $amount): bool => $amount > 0,
        ));
        if ($format === GameFormat::Imperio) {
            return [new CombatDamagePacket($eventId.'-aggregate', $sources, $result->totalCastleDamage)];
        }

        $packets = [];
        foreach ($result->castleDamageByAttacker as $attackerId => $amount) {
            if ($amount <= 0) {
                continue;
            }
            $packets[] = new CombatDamagePacket($eventId.'-'.$attackerId, [$attackerId], $amount);
        }

        return $packets;
    }
}
