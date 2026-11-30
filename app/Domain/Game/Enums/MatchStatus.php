<?php

namespace App\Domain\Game\Enums;

enum MatchStatus: string
{
    case Pending = 'pending';
    case Active = 'active';
    case Paused = 'paused';
    case Finished = 'finished';
    case Cancelled = 'cancelled';
}
