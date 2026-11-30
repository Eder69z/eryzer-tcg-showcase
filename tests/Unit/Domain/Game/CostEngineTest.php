<?php

namespace Tests\Unit\Domain\Game;

use App\Domain\Game\Data\RuleSetIdentity;
use App\Domain\Game\Enums\GameFormat;
use App\Domain\Game\Rules\CostEngine;
use App\Domain\Game\Rules\FormatRuleSetRegistry;
use PHPUnit\Framework\TestCase;

final class CostEngineTest extends TestCase
{
    public function test_same_reduction_obeys_each_ruleset_minimum(): void
    {
        $engine = new CostEngine;
        $registry = new FormatRuleSetRegistry;
        $imperio = $registry->resolve(new RuleSetIdentity(
            GameFormat::Imperio,
            'IMP-RULES-2026-08-06',
            str_repeat('a', 64),
        ));
        $fx = $registry->resolve(new RuleSetIdentity(
            GameFormat::FuriaExtendido,
            'FX-RULES-2026-07-08',
            str_repeat('b', 64),
        ));
        $modifiers = [['id' => 'large-reduction', 'amount' => -5, 'source' => ['rule' => 'fixture']]];

        $imperioCost = $engine->quote(3, $modifiers, $imperio->minimumEffectiveGoldCost());
        $fxCost = $engine->quote(3, $modifiers, $fx->minimumEffectiveGoldCost());

        self::assertSame(1, $imperioCost->effectiveGold);
        self::assertSame(-2, $imperioCost->modifiers[0]['applied_amount']);
        self::assertSame(0, $fxCost->effectiveGold);
        self::assertSame(-3, $fxCost->modifiers[0]['applied_amount']);
    }

    public function test_additional_costs_do_not_change_effective_gold(): void
    {
        $additional = [['type' => 'discard', 'quantity' => 1]];
        $quote = (new CostEngine)->quote(2, [['amount' => -1]], 1, $additional);

        self::assertSame(1, $quote->effectiveGold);
        self::assertSame($additional, $quote->additionalCosts);
        self::assertSame($additional, $quote->toArray()['additional_costs']);
    }
}
