<?php

namespace App\Domain\Game\Enums;

enum DamageAssignmentStep: string
{
    case StartTriggers = 'start_triggers';
    case StartCards = 'start_cards';
    case Calculate = 'calculate';
    case BeforeDamageResponses = 'before_damage_responses';
    case DealDamage = 'deal_damage';
    case DamageReplacements = 'damage_replacements';
    case AfterDamageResponses = 'after_damage_responses';
    case DestroyCombatants = 'destroy_combatants';
    case DestructionPrevention = 'destruction_prevention';
    case ApplyDestruction = 'apply_destruction';
    case DamageTriggers = 'damage_triggers';
    case DestructionTriggers = 'destruction_triggers';
    case Complete = 'complete';
}
