<?php

namespace Tests\Unit\Domain\Game;

use App\Domain\Game\Rules\ResolutionOrder;
use App\Domain\Game\Rules\ResponseWindowPolicy;
use App\Domain\Game\Rules\RuleKnowledgeStatus;
use PHPUnit\Framework\TestCase;

final class ResponseWindowPolicyTest extends TestCase
{
    public function test_normal_response_passes_once_but_inherited_lifo_remains_unverified(): void
    {
        $policy = ResponseWindowPolicy::normalResponse();

        self::assertSame(RuleKnowledgeStatus::Unverified, $policy->status);
        self::assertSame(1, $policy->passesToResolve);
        self::assertSame(ResolutionOrder::LastInFirstOut, $policy->resolutionOrder);
        self::assertSame('unverified', $policy->snapshot()['status']);
    }

    public function test_historical_two_pass_snapshot_remains_restorable_for_replay(): void
    {
        $policy = ResponseWindowPolicy::legacyCompatibility();

        self::assertSame('legacy-response-chain-v1', $policy->id);
        self::assertSame(2, $policy->passesToResolve);
        self::assertSame(RuleKnowledgeStatus::Unverified, $policy->status);
    }

    public function test_talisman_war_only_verifies_the_consecutive_pass_threshold(): void
    {
        $policy = ResponseWindowPolicy::talismanWar();

        self::assertSame(RuleKnowledgeStatus::Verified, $policy->status);
        self::assertSame(2, $policy->passesToResolve);
        self::assertSame(ResolutionOrder::RuleSetDefined, $policy->resolutionOrder);
    }
}
