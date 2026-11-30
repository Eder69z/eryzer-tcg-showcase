<?php

namespace App\Domain\Game\Rules;

use App\Domain\Game\Data\DamageAssignmentState;
use App\Domain\Game\Enums\DamageAssignmentStep;
use App\Domain\Game\Enums\GameFormat;

final class DamageAssignmentSequence
{
    public function start(GameFormat $format): DamageAssignmentState
    {
        return new DamageAssignmentState(match ($format) {
            GameFormat::Imperio => [
                DamageAssignmentStep::StartTriggers,
                DamageAssignmentStep::StartCards,
                DamageAssignmentStep::Calculate,
                DamageAssignmentStep::BeforeDamageResponses,
                DamageAssignmentStep::DealDamage,
                DamageAssignmentStep::DestroyCombatants,
                DamageAssignmentStep::ApplyDestruction,
                DamageAssignmentStep::DamageTriggers,
                DamageAssignmentStep::DestructionTriggers,
                DamageAssignmentStep::Complete,
            ],
            GameFormat::FuriaExtendido => [
                DamageAssignmentStep::Calculate,
                DamageAssignmentStep::BeforeDamageResponses,
                DamageAssignmentStep::DamageReplacements,
                DamageAssignmentStep::DealDamage,
                DamageAssignmentStep::AfterDamageResponses,
                DamageAssignmentStep::DestroyCombatants,
                DamageAssignmentStep::DestructionPrevention,
                DamageAssignmentStep::ApplyDestruction,
                DamageAssignmentStep::DamageTriggers,
                DamageAssignmentStep::DestructionTriggers,
                DamageAssignmentStep::Complete,
            ],
        });
    }
}
