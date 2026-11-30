<?php

namespace App\Domain\Game\Rules;

use App\Domain\Game\Data\ConditionContext;
use App\Domain\Game\Data\ConditionDefinition;
use App\Domain\Game\Data\ConditionEvaluation;
use App\Domain\Game\Enums\ConditionType;

final class ConditionEvaluator
{
    /** @param list<ConditionDefinition> $conditions */
    public function evaluateAll(array $conditions, ConditionContext $context): ConditionEvaluation
    {
        $failed = [];
        foreach ($conditions as $condition) {
            if (! $this->matches($condition, $context)) {
                $failed[] = $condition->id;
            }
        }

        return new ConditionEvaluation($failed === [], $failed);
    }

    private function matches(ConditionDefinition $condition, ConditionContext $context): bool
    {
        return match ($condition->type) {
            ConditionType::ControllerIsActivePlayer => $context->controllerPlayerId === $context->activePlayerId,
            ConditionType::PhaseIs => $context->phase === ($condition->parameters['value'] ?? null),
            ConditionType::StepIs => $context->step === ($condition->parameters['value'] ?? null),
            ConditionType::SourceZoneIs => in_array(
                $context->sourceZone,
                (array) ($condition->parameters['zones'] ?? []),
                true,
            ),
            ConditionType::OncePerTurn => ! ($context->abilityUsedThisTurn[
                (string) ($condition->parameters['ability_id'] ?? '')
            ] ?? false),
            ConditionType::ControlsRace => ($context->controlledRaceCounts[
                $this->normalize((string) ($condition->parameters['race'] ?? ''))
            ] ?? 0) >= (int) ($condition->parameters['minimum'] ?? 1),
            ConditionType::ControlsOnlyRace => $context->onlyControlsRace[
                $this->normalize((string) ($condition->parameters['race'] ?? ''))
            ] ?? false,
            ConditionType::ControlsMinimumGold => $context->controllerGoldCount
                >= (int) ($condition->parameters['minimum'] ?? 0),
            // Basoon ("si controlas dos o menos Oros").
            ConditionType::ControlsMaximumGold => $context->controllerGoldCount
                <= (int) ($condition->parameters['maximum'] ?? 0),
            // Libro de las Obras IMP (ADR-2304): «si tu oponente controla dos o más Oros que tú» (`by_at_least`, 1 por defecto).
            ConditionType::ControlsFewerGoldThanOpponent => $context->opponentGoldCount - $context->controllerGoldCount
                >= max(1, (int) ($condition->parameters['by_at_least'] ?? 1)),
            ConditionType::ControlsNoMoreGoldThanOpponent => $context->controllerGoldCount <= $context->opponentGoldCount,
            ConditionType::DidNotPutGoldThisTurn => ! $context->putGoldThisTurn,
            ConditionType::OpponentAttackedLastTurn => $context->opponentAttackedLastTurn,
            ConditionType::ImperioActivatedTiming => (
                $context->phase === 'vigilia'
                && $context->controllerPlayerId === $context->activePlayerId
            ) || (
                $context->phase === 'batalla_mitologica'
                && $context->step === 'guerra_talismanes'
                && $context->controllerPlayerId === $context->priorityPlayerId
            ),
            ConditionType::DamageOpportunityHeld => $context->damageOpportunityHeld,
            ConditionType::OpponentCemeteryNotEmpty => $context->opponentCemeteryCount > 0,
            ConditionType::QueryHasCards => $context->queriesWithCards[
                ConditionContext::queryConditionKey($condition->parameters)
            ] ?? false,
            // Lahmu ("Sólo puedes controlar un Lahmu"): la misma consulta, sin resultados.
            ConditionType::QueryHasNoCards => ! ($context->queriesWithCards[
                ConditionContext::queryConditionKey($condition->parameters)
            ] ?? true),
            ConditionType::ControllerHandAtMost => $context->controllerHandCount
                <= (int) ($condition->parameters['maximum'] ?? 0),
            ConditionType::BearerDealtDamageThisTurn => $context->bearerDealtDamageThisTurn,
            ConditionType::SourceAttackedThisTurn => $context->sourceAttackedThisTurn,
            ConditionType::SourceNotAttackedThisTurn => ! $context->sourceAttackedThisTurn,
            ConditionType::SourceEnteredThisTurn => $context->sourceEnteredThisTurn,
            ConditionType::SourceDealtDamageThisTurn => $context->sourceDealtDamageThisTurn,
            ConditionType::BearerDidNotAttackLastOwnTurn => ! $context->bearerAttackedLastOwnTurn,
            ConditionType::ControllerPlayedOtherCardThisTurn => $context->playedOtherCardTypes[
                $this->normalize((string) ($condition->parameters['card_type'] ?? ''))
            ] ?? false,
            ConditionType::OpponentPutGoldThisTurnAtLeast => $context->opponentGoldPutThisTurn
                >= max(1, (int) ($condition->parameters['count'] ?? 1)),
            ConditionType::NotControllerFirstTurn => $context->turnNumber >= 3,
        };
    }

    private function normalize(string $value): string
    {
        return str_replace(
            ['á', 'é', 'í', 'ó', 'ú', 'ü'],
            ['a', 'e', 'i', 'o', 'u', 'u'],
            mb_strtolower(trim($value)),
        );
    }
}
