<?php

namespace App\Domain\Game\Rules;

use App\Domain\Game\Data\EffectiveStrengthResult;
use App\Domain\Game\Data\StrengthModifier;
use App\Domain\Game\Enums\GameFormat;
use App\Domain\Game\Enums\StrengthModifierKind;
use InvalidArgumentException;

final class EffectiveStrengthCalculator
{
    /** @param list<StrengthModifier> $modifiers */
    public function calculate(int $printedStrength, array $modifiers, GameFormat $format): EffectiveStrengthResult
    {
        if ($printedStrength < 0) {
            throw new InvalidArgumentException('Printed strength cannot be negative.');
        }
        foreach ($modifiers as $modifier) {
            if (! $modifier instanceof StrengthModifier) {
                throw new InvalidArgumentException('Invalid strength modifier.');
            }
        }

        usort($modifiers, static fn (StrengthModifier $left, StrengthModifier $right): int => [
            $left->sequence,
            $left->id,
        ] <=> [
            $right->sequence,
            $right->id,
        ]);

        $permanent = array_values(array_filter(
            $modifiers,
            static fn (StrengthModifier $modifier): bool => $modifier->kind === StrengthModifierKind::PermanentBase,
        ));
        // "Duplica los bonificadores de Fuerza aplicados a este Aliado" (Heracles
        // Impuro): sólo los bonificadores, positivos o negativos (DAR FX 1.F p.3);
        // no la Fuerza impresa, los establecedores ni los permanentes.
        $bonusFactor = 1;
        foreach ($modifiers as $modifier) {
            if ($modifier->kind === StrengthModifierKind::BonusMultiplier) {
                $bonusFactor *= $modifier->value;
            }
        }
        $timed = array_values(array_filter(
            $modifiers,
            static fn (StrengthModifier $modifier): bool => ! in_array(
                $modifier->kind,
                [StrengthModifierKind::PermanentBase, StrengthModifierKind::BonusMultiplier],
                true,
            ),
        ));

        $value = max(0, $printedStrength + array_sum(array_map(
            static fn (StrengthModifier $modifier): int => $modifier->value,
            $permanent,
        )));
        $trace = [[
            'stage' => 'base',
            'printed' => $printedStrength,
            'permanent_delta' => $value - $printedStrength,
            'result' => $value,
        ]];

        foreach ($timed as $modifier) {
            $before = $value;
            $value = match ($modifier->kind) {
                StrengthModifierKind::Setter => $modifier->value,
                StrengthModifierKind::Multiplier => $value * $modifier->value,
                // Nunca baja de 0, tampoco en un paso intermedio (Eder 2026-10-30, ADR-814).
                StrengthModifierKind::Bonus => max(0, $value + $modifier->value * $bonusFactor),
                StrengthModifierKind::PermanentBase, StrengthModifierKind::BonusMultiplier => throw new InvalidArgumentException(
                    'Permanent base and bonus multiplier modifiers are not sequential steps.',
                ),
            };
            $trace[] = [
                'stage' => $modifier->kind->value,
                'modifier_id' => $modifier->id,
                'source_instance_id' => $modifier->sourceInstanceId,
                'sequence' => $modifier->sequence,
                'value' => $modifier->value,
                'before' => $before,
                'result' => $value,
            ];
        }

        $unverifiedKind = match ($format) {
            GameFormat::FuriaExtendido => StrengthModifierKind::Multiplier,
            GameFormat::Imperio => StrengthModifierKind::PermanentBase,
        };
        $hasUnverifiedKind = false;
        foreach ($modifiers as $modifier) {
            if ($modifier->kind === $unverifiedKind) {
                $hasUnverifiedKind = true;
                break;
            }
        }
        $status = $hasUnverifiedKind ? RuleKnowledgeStatus::Unverified : RuleKnowledgeStatus::Verified;

        return new EffectiveStrengthResult($printedStrength, $value, $status, $trace);
    }
}
