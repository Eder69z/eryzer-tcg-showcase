<?php

namespace App\Domain\Game\Enums;

enum TargetControllerRelation: string
{
    case Any = 'any';
    case Self = 'self';
    case Opponent = 'opponent';
}
