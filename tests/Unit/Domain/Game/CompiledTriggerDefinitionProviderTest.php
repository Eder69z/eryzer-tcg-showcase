<?php

namespace Tests\Unit\Domain\Game;

use App\Domain\Game\Enums\CanonicalEventType;
use App\Domain\Game\Rules\ConditionEvaluator;
use App\Models\GameMatch;
use App\Services\CardEffectRegistry;
use App\Services\CompiledTriggerDefinitionProvider;
use App\Services\EffectTargetResolver;
use App\Services\ImperioContinuousEffectService;
use App\Services\MatchCardFacts;
use App\Services\MatchEffectConditionGuard;
use Tests\TestCase;

final class CompiledTriggerDefinitionProviderTest extends TestCase
{
    public function test_incomplete_trigger_metadata_is_not_compiled_by_assumption(): void
    {
        $definition = (object) [
            'effect_key' => 'test.block',
            'activeVersion' => (object) [
                'definition_json' => ['trigger' => ['type' => 'declared_blocker']],
                'implementation_hash' => str_repeat('a', 64),
            ],
        ];
        $match = new GameMatch(['format_code' => 'imperio', 'rules_version' => 'IMP-RULES-2026-08-06']);

        $result = (new CompiledTriggerDefinitionProvider(
            new CardEffectRegistry(new MatchCardFacts),
            new MatchEffectConditionGuard(new ConditionEvaluator, new MatchCardFacts, app(EffectTargetResolver::class)),
            app(ImperioContinuousEffectService::class),
        ))->compile(
            $match,
            CanonicalEventType::BlockerDeclared,
            [$definition],
        );

        self::assertSame([], $result);
    }

    public function test_explicit_block_trigger_metadata_compiles_with_match_ruleset(): void
    {
        $definition = (object) [
            'id' => '01KTESTDEFINITION000000000',
            'effect_key' => 'test.block',
            'activeVersion' => (object) [
                'id' => 42,
                'definition_json' => ['trigger' => [
                    'type' => 'declared_blocker',
                    'source_zones' => ['defense_line'],
                    'optional' => false,
                ]],
                'implementation_hash' => str_repeat('a', 64),
            ],
        ];
        $match = new GameMatch(['format_code' => 'imperio', 'rules_version' => 'IMP-RULES-2026-08-06']);

        $result = (new CompiledTriggerDefinitionProvider(
            new CardEffectRegistry(new MatchCardFacts),
            new MatchEffectConditionGuard(new ConditionEvaluator, new MatchCardFacts, app(EffectTargetResolver::class)),
            app(ImperioContinuousEffectService::class),
        ))->compile(
            $match,
            CanonicalEventType::BlockerDeclared,
            [$definition],
        );

        self::assertCount(1, $result);
        self::assertSame('IMP-RULES-2026-08-06', $result[0]->rulesRevision);
        self::assertSame(['defense_line'], $result[0]->sourceZones);
        self::assertSame('01KTESTDEFINITION000000000', $result[0]->effectDefinitionId);
        self::assertSame(42, $result[0]->effectVersionId);
    }
}
