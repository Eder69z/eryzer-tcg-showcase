<?php

namespace App\Domain\Game\Rules;

use App\Domain\Game\Contracts\FormatRuleSet;
use App\Domain\Game\Data\AttackCancellationPolicy;
use App\Domain\Game\Data\RuleSetIdentity;
use App\Domain\Game\Data\TurnStructurePolicy;
use App\Domain\Game\Enums\GameFormat;

final readonly class FuriaExtendidoRuleSet implements FormatRuleSet
{
    public function __construct(private RuleSetIdentity $identity) {}

    public function identity(): RuleSetIdentity
    {
        return $this->identity;
    }

    public function cardPlayPipeline(): array
    {
        return [
            'declare_and_choose',
            'calculate_and_pay_costs',
            'considered_played',
            'controller_triggers',
            'opponent_triggers',
            'response_window',
            'opponent_prevention_window',
            'resolve_or_annul',
        ];
    }

    public function groupingPipeline(): array
    {
        return [
            'group_cards',
            'resolve_phase_start_triggers',
            'play_phase_start_cards',
            'expire_until_next_turn_or_grouping',
        ];
    }

    public function finalPhasePipeline(): array
    {
        return [
            'resolve_phase_start_triggers',
            'expire_until_end_of_turn',
            'remove_virtual_gold',
            'draw',
            'resolve_draw_triggers',
            'enforce_hand_limit',
            'resolve_discard_triggers',
            'end_turn',
        ];
    }

    public function minimumEffectiveGoldCost(): int
    {
        return $this->costReductionFloor()->reduceMinimum;
    }

    /**
     * DAR FX ago-2025, 6.1.3, p. 19: una reducción sin mínimo llega a 0. Los modificadores
     * del catálogo FX sin `reduction_kind` conservan su piso propio (`allows_zero_cost`).
     */
    public function costReductionFloor(): CostReductionFloorPolicy
    {
        return new CostReductionFloorPolicy(reduceMinimum: 0, costsLessMinimum: 0);
    }

    /** DAR FX ago-2025, 6.4, p. 20: con "hasta" se elige al menos 1. */
    public function upToMinimumSelection(): int
    {
        return 1;
    }

    /** "Luego" sólo ordena los pasos (convención Eryzer, `KEYWORDS_CARTAS.md` sección 5). */
    public function thenConnectorSemantics(): ThenConnectorSemantics
    {
        return ThenConnectorSemantics::OrderOnly;
    }

    /** Sin límite por defecto: sólo el que declara la carta. */
    public function abilityUsesPerTurn(): AbilityUsesPerTurnPolicy
    {
        return AbilityUsesPerTurnPolicy::unlimited();
    }

    public function turnStructure(): TurnStructurePolicy
    {
        return new TurnStructurePolicy(
            phases: ['agrupacion', 'vigilia', 'batalla_mitologica', 'final'],
            firstTurnPhase: 'vigilia',
            firstTurnStep: 'main',
            vigilPipeline: [
                'resolve_vigil_start_triggers',
                'put_normal_gold',
                'active_player_actions',
                'resolve_vigil_closing_abilities',
                'choose_battle_or_final',
            ],
            battlePipeline: [
                'declare_attackers',
                'resolve_attack_declaration_triggers',
                'declare_blockers',
                'resolve_block_declaration_triggers',
                'alternate_talisman_war_priority',
                'calculate_combat_force_difference',
                'open_would_receive_damage_window',
                'apply_banish_damage_replacements_first',
                'deal_combat_damage',
                'open_received_damage_window',
                'determine_allies_destroyed_by_force_comparison',
                'open_destruction_prevention_window_active_player_first',
                'apply_unprevented_destruction',
                'resolve_combat_damage_triggers',
                'resolve_force_destruction_triggers',
            ],
            zeroAttackersStatus: RuleKnowledgeStatus::Unverified,
            zeroAttackersOutcome: null,
            attackCancellation: new AttackCancellationPolicy(
                RuleKnowledgeStatus::Verified,
                true,
                false,
            ),
        );
    }

    public function putIntoPlay(): PutIntoPlayPolicy
    {
        return new PutIntoPlayPolicy(RuleKnowledgeStatus::Verified, false, false, true);
    }

    public function talismanWarPassesToClose(): int
    {
        return 2;
    }

    /** DAR FX ago-2025, 6.1 C-E y 4.8: al jugar, primero quien jugó la carta. */
    public function triggerPriorityHolder(): TriggerPriorityHolder
    {
        return TriggerPriorityHolder::PlayerWhoPlayedFirst;
    }

    public function engineFamily(): GameFormat
    {
        return GameFormat::FuriaExtendido;
    }

    /** FX no tiene Mulligan gratuito: cada Mulligan roba una carta menos. */
    public function freeMulliganMaxGold(): ?int
    {
        return null;
    }

    /** Toda carta FX jugable tiene su entrada en `CardPlayCatalog` (también las sin habilidad). */
    public function playsCardsWithoutAbility(): bool
    {
        return false;
    }
}
