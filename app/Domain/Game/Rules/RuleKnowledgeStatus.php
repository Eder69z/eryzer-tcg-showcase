<?php

namespace App\Domain\Game\Rules;

enum RuleKnowledgeStatus: string
{
    case Verified = 'verified';
    case Unverified = 'unverified';
    case Ambiguous = 'ambiguous';
}
