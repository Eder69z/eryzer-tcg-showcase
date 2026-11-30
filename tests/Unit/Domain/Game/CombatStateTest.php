<?php

namespace Tests\Unit\Domain\Game;

use App\Domain\Game\Data\CombatState;
use App\Domain\Game\Data\RuleSetIdentity;
use App\Domain\Game\Enums\CombatStep;
use App\Domain\Game\Enums\GameFormat;
use App\Domain\Game\Rules\FuriaExtendidoRuleSet;
use App\Domain\Game\Rules\ImperioRuleSet;
use DomainException;
use PHPUnit\Framework\TestCase;

final class CombatStateTest extends TestCase
{
    public function test_block_triggers_are_a_real_step_before_talisman_war(): void
    {
        $combat = new CombatState(
            CombatStep::DeclareBlockers,
            'attacker',
            'defender',
            ['ally-1', 'ally-2'],
        );

        $afterBlocks = $combat->withDeclaredBlockers(['ally-1' => 'blocker-1']);
        $war = $afterBlocks->afterBlockDeclarationTriggers();
        $damage = $war->afterTalismanWar();

        self::assertSame(CombatStep::ResolveBlockDeclarationTriggers, $afterBlocks->step);
        self::assertSame(CombatStep::TalismanWar, $war->step);
        self::assertSame(CombatStep::DamageAssignment, $damage->step);
        self::assertSame('blocker-1', $damage->blockerIdByAttackerId['ally-1']);
    }

    public function test_cancelled_attack_still_remains_in_talisman_war_until_priority_closes(): void
    {
        $combat = (new CombatState(
            CombatStep::DeclareBlockers,
            'attacker',
            'defender',
            ['ally-1'],
        ))->withDeclaredBlockers([])->afterBlockDeclarationTriggers();

        $policy = (new FuriaExtendidoRuleSet(new RuleSetIdentity(
            GameFormat::FuriaExtendido,
            'test-rules',
            str_repeat('a', 64),
        )))->turnStructure()->attackCancellation;
        $cancelled = $combat->cancelAttack($policy);

        self::assertTrue($cancelled->attackCancelled);
        self::assertSame(CombatStep::TalismanWar, $cancelled->step);
    }

    public function test_imperio_attack_cancellation_fails_closed_while_unverified(): void
    {
        $combat = (new CombatState(
            CombatStep::DeclareBlockers,
            'attacker',
            'defender',
            ['ally-1'],
        ))->withDeclaredBlockers([])->afterBlockDeclarationTriggers();
        $policy = (new ImperioRuleSet(new RuleSetIdentity(
            GameFormat::Imperio,
            'test-rules',
            str_repeat('a', 64),
        )))->turnStructure()->attackCancellation;

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('ATTACK_CANCELLATION_UNVERIFIED');

        $combat->cancelAttack($policy);
    }

    public function test_cannot_skip_block_trigger_resolution(): void
    {
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('INVALID_COMBAT_STEP');

        (new CombatState(
            CombatStep::DeclareBlockers,
            'attacker',
            'defender',
            ['ally-1'],
        ))->afterTalismanWar();
    }
}
