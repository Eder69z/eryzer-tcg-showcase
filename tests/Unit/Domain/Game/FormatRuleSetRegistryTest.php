<?php

namespace Tests\Unit\Domain\Game;

use App\Domain\Game\Data\RuleSetIdentity;
use App\Domain\Game\Enums\GameFormat;
use App\Domain\Game\Rules\FormatRuleSetRegistry;
use App\Domain\Game\Rules\RuleKnowledgeStatus;
use DomainException;
use PHPUnit\Framework\TestCase;

final class FormatRuleSetRegistryTest extends TestCase
{
    private FormatRuleSetRegistry $registry;

    protected function setUp(): void
    {
        parent::setUp();
        $this->registry = new FormatRuleSetRegistry;
    }

    public function test_imperio_and_fx_keep_their_verified_differences(): void
    {
        $imperio = $this->registry->resolve($this->identity(
            GameFormat::Imperio,
            'IMP-RULES-2026-08-06',
        ));
        $fx = $this->registry->resolve($this->identity(
            GameFormat::FuriaExtendido,
            'FX-RULES-2026-07-08',
        ));

        self::assertSame(1, $imperio->minimumEffectiveGoldCost());
        self::assertSame(0, $fx->minimumEffectiveGoldCost());
        self::assertSame('expire_until_next_turn_or_grouping', $imperio->groupingPipeline()[0]);
        self::assertSame('expire_until_next_turn_or_grouping', $fx->groupingPipeline()[3]);
        self::assertNotContains('considered_played', $imperio->cardPlayPipeline());
        self::assertContains('considered_played', $fx->cardPlayPipeline());
        self::assertContains('opponent_prevention_window', $fx->cardPlayPipeline());
        self::assertNotContains('opponent_prevention_window', $imperio->cardPlayPipeline());
        self::assertContains('remove_virtual_gold', $fx->finalPhasePipeline());
        self::assertNotContains('remove_virtual_gold', $imperio->finalPhasePipeline());
    }

    public function test_unverified_imperio_put_into_play_is_not_filled_from_fx(): void
    {
        $imperio = $this->registry->resolve($this->identity(
            GameFormat::Imperio,
            'IMP-RULES-2026-08-06',
        ))->putIntoPlay();
        $fx = $this->registry->resolve($this->identity(
            GameFormat::FuriaExtendido,
            'FX-RULES-2026-07-08',
        ))->putIntoPlay();

        self::assertSame(RuleKnowledgeStatus::Unverified, $imperio->status);
        self::assertNull($imperio->runsPlayPipeline);
        self::assertSame(RuleKnowledgeStatus::Verified, $fx->status);
        self::assertFalse($fx->runsPlayPipeline);
        self::assertFalse($fx->canBeAnnulled);
        self::assertTrue($fx->triggersEntry);
    }

    public function test_unknown_revision_fails_closed(): void
    {
        $this->expectException(DomainException::class);

        $this->registry->resolve($this->identity(GameFormat::Imperio, 'future-unreviewed'));
    }

    private function identity(GameFormat $format, string $revision): RuleSetIdentity
    {
        return new RuleSetIdentity($format, $revision, str_repeat('a', 64));
    }
}
