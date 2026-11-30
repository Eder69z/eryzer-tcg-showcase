<?php

namespace App\Domain\Game\Data;

use App\Domain\Game\Enums\StrengthModifierKind;
use InvalidArgumentException;

final readonly class StrengthModifier
{
    public function __construct(
        public string $id,
        public StrengthModifierKind $kind,
        public int $value,
        public int $sequence,
        public string $sourceInstanceId,
    ) {
        if ($id === '' || $sourceInstanceId === '' || $sequence < 0) {
            throw new InvalidArgumentException('Strength modifiers require stable identity, source and sequence.');
        }
        if ($kind === StrengthModifierKind::Setter && $value < 0) {
            throw new InvalidArgumentException('A strength setter cannot establish a negative value.');
        }
        if (in_array($kind, [StrengthModifierKind::Multiplier, StrengthModifierKind::BonusMultiplier], true) && $value < 0) {
            throw new InvalidArgumentException('A strength multiplier cannot be negative.');
        }
    }
}
