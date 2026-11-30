<?php

namespace App\Domain\Game\Enums;

enum StrengthModifierKind: string
{
    case PermanentBase = 'permanent_base';
    case Bonus = 'bonus';
    case Setter = 'setter';
    case Multiplier = 'multiplier';
    // Heracles Impuro: multiplica cada `Bonus` del Aliado, no su valor acumulado.
    case BonusMultiplier = 'bonus_multiplier';
}
