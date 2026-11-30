<?php

namespace App\Domain\Game\Enums;

enum CombatStep: string
{
    case DeclareBlockers = 'declare_blockers';
    case ResolveBlockDeclarationTriggers = 'resolve_block_declaration_triggers';
    case TalismanWar = 'talisman_war';
    case DamageAssignment = 'damage_assignment';
    case Complete = 'complete';
}
