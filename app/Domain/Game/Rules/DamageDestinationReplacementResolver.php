<?php

namespace App\Domain\Game\Rules;

use App\Domain\Game\Data\CombatDamagePacket;
use App\Domain\Game\Data\DamageDestinationReplacement;
use DomainException;
use InvalidArgumentException;

final class DamageDestinationReplacementResolver
{
    /**
     * @param  list<CombatDamagePacket>  $packets
     * @param  list<DamageDestinationReplacement>  $replacements
     * @return list<CombatDamagePacket>
     */
    public function apply(array $packets, array $replacements): array
    {
        foreach ($packets as $packet) {
            if (! $packet instanceof CombatDamagePacket) {
                throw new InvalidArgumentException('Invalid damage packet.');
            }
        }
        foreach ($replacements as $replacement) {
            if (! $replacement instanceof DamageDestinationReplacement) {
                throw new InvalidArgumentException('Invalid damage replacement.');
            }
        }

        $byPacket = [];
        foreach ($replacements as $replacement) {
            $byPacket[$replacement->packetId][] = $replacement;
        }
        foreach ($byPacket as $packetReplacements) {
            if (count($packetReplacements) > 1) {
                throw new DomainException('DAMAGE_REPLACEMENT_ORDER_REQUIRED');
            }
        }

        return array_map(function (CombatDamagePacket $packet) use ($byPacket): CombatDamagePacket {
            $replacement = $byPacket[$packet->id][0] ?? null;
            if (! $replacement) {
                return $packet;
            }

            return $packet->withDestination($replacement->destination, $replacement->sourceInstanceId);
        }, $packets);
    }
}
