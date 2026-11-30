<?php

namespace Tests\Unit\Domain\Game;

use App\Domain\Game\Data\StrengthModifier;
use App\Domain\Game\Enums\GameFormat;
use App\Domain\Game\Enums\StrengthModifierKind;
use App\Domain\Game\Rules\EffectiveStrengthCalculator;
use App\Domain\Game\Rules\RuleKnowledgeStatus;
use PHPUnit\Framework\TestCase;

final class EffectiveStrengthCalculatorTest extends TestCase
{
    public function test_furia_example_applies_permanent_base_then_effects_in_event_order(): void
    {
        $result = (new EffectiveStrengthCalculator)->calculate(1, [
            $this->modifier('permanent', StrengthModifierKind::PermanentBase, 1, 1),
            $this->modifier('helmet', StrengthModifierKind::Bonus, 2, 2),
            $this->modifier('laverna', StrengthModifierKind::Setter, 0, 3),
            $this->modifier('escila', StrengthModifierKind::Bonus, 2, 4),
        ], GameFormat::FuriaExtendido);

        self::assertSame(2, $result->effectiveStrength);
        self::assertSame(RuleKnowledgeStatus::Verified, $result->status);
        self::assertSame(['base', 'bonus', 'setter', 'bonus'], array_column($result->trace, 'stage'));
    }

    public function test_bonus_multiplier_doubles_only_bonuses_positive_and_negative(): void
    {
        $result = (new EffectiveStrengthCalculator)->calculate(2, [
            $this->modifier('heracles-impuro', StrengthModifierKind::BonusMultiplier, 2, 0),
            $this->modifier('permanent', StrengthModifierKind::PermanentBase, 1, 1),
            $this->modifier('maza', StrengthModifierKind::Bonus, 3, 2),
            $this->modifier('invidia', StrengthModifierKind::Bonus, -1, 3),
        ], GameFormat::FuriaExtendido);

        self::assertSame(3 + 6 - 2, $result->effectiveStrength);
        self::assertSame(RuleKnowledgeStatus::Verified, $result->status);
        self::assertSame(['base', 'bonus', 'bonus'], array_column($result->trace, 'stage'));
    }

    public function test_bonus_multiplier_does_not_double_a_setter_but_doubles_later_bonuses(): void
    {
        $result = (new EffectiveStrengthCalculator)->calculate(2, [
            $this->modifier('heracles-impuro', StrengthModifierKind::BonusMultiplier, 2, 0),
            $this->modifier('maza', StrengthModifierKind::Bonus, 3, 1),
            $this->modifier('laverna', StrengthModifierKind::Setter, 1, 2),
            $this->modifier('escila', StrengthModifierKind::Bonus, 2, 3),
        ], GameFormat::FuriaExtendido);

        self::assertSame(1 + 4, $result->effectiveStrength);
    }

    public function test_negative_bonus_cannot_reduce_strength_below_zero(): void
    {
        $result = (new EffectiveStrengthCalculator)->calculate(2, [
            $this->modifier('reduction', StrengthModifierKind::Bonus, -5, 1),
        ], GameFormat::FuriaExtendido);

        self::assertSame(0, $result->effectiveStrength);
    }

    public function test_same_sequence_is_deterministic_by_stable_modifier_id(): void
    {
        $result = (new EffectiveStrengthCalculator)->calculate(3, [
            $this->modifier('z-bonus', StrengthModifierKind::Bonus, 2, 1),
            $this->modifier('a-setter', StrengthModifierKind::Setter, 1, 1),
        ], GameFormat::FuriaExtendido);

        self::assertSame(3, $result->effectiveStrength);
    }

    public function test_imperio_applies_bonus_and_multiplier_in_entry_order(): void
    {
        $result = (new EffectiveStrengthCalculator)->calculate(3, [
            $this->modifier('bonus', StrengthModifierKind::Bonus, 1, 1),
            $this->modifier('huascar', StrengthModifierKind::Multiplier, 2, 2),
            $this->modifier('later-bonus', StrengthModifierKind::Bonus, 1, 3),
        ], GameFormat::Imperio);

        self::assertSame(9, $result->effectiveStrength);
        self::assertSame(RuleKnowledgeStatus::Verified, $result->status);
    }

    public function test_format_specific_unsourced_modifier_kind_fails_closed_as_unverified(): void
    {
        $imperio = (new EffectiveStrengthCalculator)->calculate(3, [
            $this->modifier('permanent', StrengthModifierKind::PermanentBase, 1, 1),
        ], GameFormat::Imperio);
        $furia = (new EffectiveStrengthCalculator)->calculate(3, [
            $this->modifier('multiplier', StrengthModifierKind::Multiplier, 2, 1),
        ], GameFormat::FuriaExtendido);

        self::assertSame(RuleKnowledgeStatus::Unverified, $imperio->status);
        self::assertSame(RuleKnowledgeStatus::Unverified, $furia->status);
    }

    private function modifier(string $id, StrengthModifierKind $kind, int $value, int $sequence): StrengthModifier
    {
        return new StrengthModifier($id, $kind, $value, $sequence, 'source-'.$id);
    }
}
