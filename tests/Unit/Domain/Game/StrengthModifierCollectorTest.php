<?php

namespace Tests\Unit\Domain\Game;

use App\Domain\Game\Enums\StrengthModifierKind;
use App\Domain\Game\Rules\StrengthModifierCollector;
use PHPUnit\Framework\TestCase;

final class StrengthModifierCollectorTest extends TestCase
{
    public function test_collects_only_typed_modifiers_for_the_requested_card(): void
    {
        $result = (new StrengthModifierCollector)->forCard('target', [
            ['id' => 'ignored-card', 'kind' => 'modify_strength', 'target_instance_id' => 'other', 'source_instance_id' => 's1', 'value' => 9],
            ['id' => 'bonus', 'kind' => 'modify_strength', 'target_instance_id' => 'target', 'source_instance_id' => 's2', 'value' => 2],
            ['id' => 'setter', 'kind' => 'set_strength', 'target_instance_id' => 'target', 'source_instance_id' => 's3', 'value' => 0],
            ['id' => 'unrelated', 'kind' => 'grant_keyword', 'target_instance_id' => 'target', 'source_instance_id' => 's4', 'value' => 4],
        ]);

        self::assertSame(['bonus', 'setter'], array_map(static fn ($modifier): string => $modifier->id, $result));
        self::assertSame(
            [StrengthModifierKind::Bonus, StrengthModifierKind::Setter],
            array_map(static fn ($modifier): StrengthModifierKind => $modifier->kind, $result),
        );
    }

    public function test_strength_immunity_preserves_only_the_permanent_base_already_applied_to_that_card(): void
    {
        $target = ['target_instance_id' => 'target', 'source_instance_id' => 'source'];
        $result = (new StrengthModifierCollector)->forCard('target', [
            $target + ['id' => 'old-gain', 'kind' => 'modify_strength', 'value' => 2, 'expires' => 'permanent'],
            $target + ['id' => 'old-loss', 'kind' => 'permanent_strength', 'value' => -1],
            $target + ['id' => 'turn-bonus', 'kind' => 'modify_strength', 'value' => 4, 'expires' => 'turn_end'],
            $target + ['id' => 'weapon', 'kind' => 'strength_bonus', 'value' => 3, 'attached_weapon' => true],
            $target + ['id' => 'setter', 'kind' => 'set_strength', 'value' => 0],
            $target + ['id' => 'multiplier', 'kind' => 'multiply_strength', 'value' => 2],
            $target + ['kind' => StrengthModifierCollector::IMMUNITY_KIND],
            ['id' => 'other', 'target_instance_id' => 'other', 'kind' => 'permanent_strength', 'value' => 9],
        ]);

        self::assertSame(['old-gain', 'old-loss'], array_column($result, 'id'));
        self::assertSame([StrengthModifierKind::PermanentBase, StrengthModifierKind::PermanentBase], array_column($result, 'kind'));
        self::assertSame([2, -1], array_column($result, 'value'));
    }
}
