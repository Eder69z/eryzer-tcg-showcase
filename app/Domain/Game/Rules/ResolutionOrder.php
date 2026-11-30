<?php

namespace App\Domain\Game\Rules;

enum ResolutionOrder: string
{
    case LastInFirstOut = 'last_in_first_out';
    case RuleSetDefined = 'ruleset_defined';
}
