<?php

namespace App\Domain\Game\Enums;

enum MatchMode: string
{
    case CasualOneVsOne = 'casual_1v1';
    case RankedOneVsOne = 'ranked_1v1';
    case TournamentOneVsOne = 'tournament_1v1';
}
