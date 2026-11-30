<?php

namespace App\Domain\Game\Enums;

enum DamageDestination: string
{
    case Cemetery = 'cemetery';
    case Banishment = 'banishment';
}
