<?php

namespace App\Domain\Game\Rules;

use InvalidArgumentException;

final class CardResolutionDestination
{
    public const ZONES = [
        'castle',
        'hand',
        'gold_reserve',
        'paid_gold',
        'defense_line',
        'attack_line',
        'support_line',
        'cemetery',
        'banishment',
    ];

    public function forPlayedCard(string $cardType, ?string $explicitDestination = null): string
    {
        if ($explicitDestination !== null) {
            if (! in_array($explicitDestination, self::ZONES, true)) {
                throw new InvalidArgumentException('Unsupported explicit card destination.');
            }

            return $explicitDestination;
        }

        $type = $this->normalize($cardType);

        if (str_contains($type, 'oro')) {
            return 'gold_reserve';
        }
        if (str_contains($type, 'talisman')) {
            return 'cemetery';
        }
        if (str_contains($type, 'aliado')) {
            return 'defense_line';
        }
        if (str_contains($type, 'totem')) {
            return 'support_line';
        }
        if (str_contains($type, 'arma')) {
            throw new InvalidArgumentException('Weapon play requires a valid bearer.');
        }

        throw new InvalidArgumentException('Unknown card type destination.');
    }

    public function isPublic(string $zone): bool
    {
        return in_array($zone, [
            'gold_reserve',
            'paid_gold',
            'defense_line',
            'attack_line',
            'support_line',
            'cemetery',
            'banishment',
        ], true);
    }

    private function normalize(string $value): string
    {
        return str_replace(
            ['á', 'é', 'í', 'ó', 'ú', 'ü'],
            ['a', 'e', 'i', 'o', 'u', 'u'],
            mb_strtolower(trim($value)),
        );
    }
}
