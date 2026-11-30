<?php

namespace Tests\Unit\Domain\Game;

use App\Domain\Game\Data\RuleSetIdentity;
use App\Domain\Game\Enums\GameFormat;
use App\Domain\Game\Rules\FuriaExtendidoRuleSet;
use App\Domain\Game\Rules\ImperioRuleSet;
use App\Domain\Game\Rules\RuleKnowledgeStatus;
use PHPUnit\Framework\TestCase;

final class TurnStructurePolicyTest extends TestCase
{
    public function test_formats_share_phase_names_but_not_vigil_or_battle_pipelines(): void
    {
        $imperio = (new ImperioRuleSet($this->identity(GameFormat::Imperio)))->turnStructure();
        $fx = (new FuriaExtendidoRuleSet($this->identity(GameFormat::FuriaExtendido)))->turnStructure();

        self::assertSame($imperio->phases, $fx->phases);
        self::assertSame('vigilia', $imperio->firstTurnPhase);
        self::assertSame('vigilia', $fx->firstTurnPhase);
        self::assertSame('main', $imperio->firstTurnStep);
        self::assertSame('main', $fx->firstTurnStep);
        self::assertNotSame($imperio->vigilPipeline, $fx->vigilPipeline);
        self::assertNotSame($imperio->battlePipeline, $fx->battlePipeline);
        self::assertContains('play_attack_start_cards', $imperio->battlePipeline);
        self::assertNotContains('play_attack_start_cards', $fx->battlePipeline);
        self::assertContains('open_would_receive_damage_window', $fx->battlePipeline);
    }

    public function test_zero_attackers_is_verified_only_for_imperio(): void
    {
        $imperio = (new ImperioRuleSet($this->identity(GameFormat::Imperio)))->turnStructure();
        $fx = (new FuriaExtendidoRuleSet($this->identity(GameFormat::FuriaExtendido)))->turnStructure();

        self::assertSame(RuleKnowledgeStatus::Verified, $imperio->zeroAttackersStatus);
        self::assertSame('end_battle_and_continue_to_final', $imperio->zeroAttackersOutcome);
        self::assertSame(RuleKnowledgeStatus::Unverified, $fx->zeroAttackersStatus);
        self::assertNull($fx->zeroAttackersOutcome);
        self::assertSame(RuleKnowledgeStatus::Unverified, $imperio->attackCancellation->status);
        self::assertSame(RuleKnowledgeStatus::Verified, $fx->attackCancellation->status);
        self::assertTrue($fx->attackCancellation->returnsAttackersToDefense);
        self::assertFalse($fx->attackCancellation->endsTalismanWar);
    }

    private function identity(GameFormat $format): RuleSetIdentity
    {
        return new RuleSetIdentity($format, 'test-rules', str_repeat('a', 64));
    }
}
