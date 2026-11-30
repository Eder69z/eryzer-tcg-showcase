<?php

namespace App\Domain\Game\Rules;

use App\Domain\Game\Contracts\FormatRuleSet;
use App\Domain\Game\Data\AttackCancellationPolicy;
use App\Domain\Game\Data\RuleSetIdentity;
use App\Domain\Game\Data\TurnStructurePolicy;
use App\Domain\Game\Enums\GameFormat;

final readonly class ImperioRuleSet implements FormatRuleSet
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
            'active_player_triggers',
            'opponent_triggers',
            'response_window',
            'resolve_or_annul',
        ];
    }

    public function groupingPipeline(): array
    {
        return [
            'expire_until_next_turn_or_grouping',
            'group_cards',
            'resolve_phase_start_triggers',
            'play_phase_start_cards',
        ];
    }

    public function finalPhasePipeline(): array
    {
        return [
            'resolve_phase_start_triggers',
            'play_phase_start_cards',
            'expire_until_end_of_turn',
            'draw',
            'enforce_hand_limit',
            'resolve_discard_triggers',
            'end_turn',
        ];
    }

    public function minimumEffectiveGoldCost(): int
    {
        return $this->costReductionFloor()->reduceMinimum;
    }

    /** DAR IMP abr-2026, 6.B1 y 6.B2, p. 12; glosario "Reducción de costes...", pp. 30-31. */
    public function costReductionFloor(): CostReductionFloorPolicy
    {
        return new CostReductionFloorPolicy(reduceMinimum: 1, costsLessMinimum: 0);
    }

    /** DAR IMP abr-2026, glosario "Hasta", p. 23: se puede elegir 0. */
    public function upToMinimumSelection(): int
    {
        return 0;
    }

    /** DAR IMP abr-2026, glosario "Luego", p. 24. */
    public function thenConnectorSemantics(): ThenConnectorSemantics
    {
        return ThenConnectorSemantics::RequiresCompletePrevious;
    }

    /** DAR IMP abr-2026, 7.5, p. 14; una vez por cada momento de disparo (Eder, 20-11-2026). */
    public function abilityUsesPerTurn(): AbilityUsesPerTurnPolicy
    {
        return new AbilityUsesPerTurnPolicy(defaultMaxUses: 1, countsPerTriggerMoment: true);
    }

    public function turnStructure(): TurnStructurePolicy
    {
        return new TurnStructurePolicy(
            phases: ['agrupacion', 'vigilia', 'batalla_mitologica', 'final'],
            firstTurnPhase: 'vigilia',
            firstTurnStep: 'main',
            vigilPipeline: [
                'expire_until_next_vigil',
                'resolve_vigil_start_triggers',
                'play_vigil_start_cards',
                'put_normal_gold',
                'active_player_actions',
                'choose_battle_or_final',
            ],
            battlePipeline: [
                'resolve_battle_start_triggers',
                'play_battle_start_cards',
                'resolve_attack_start_triggers',
                'play_attack_start_cards',
                'declare_attackers',
                'resolve_attack_declaration_triggers',
                'resolve_block_start_triggers',
                'play_block_start_cards',
                'declare_blockers',
                'resolve_block_declaration_triggers',
                'resolve_talisman_war_start_triggers',
                'play_talisman_war_start_cards',
                'alternate_talisman_war_priority',
                'resolve_damage_assignment_start_triggers',
                'play_damage_assignment_start_cards',
                'apply_combat_damage_rules',
                'determine_allies_destroyed_by_force_comparison',
                'apply_unprevented_destruction',
                'resolve_combat_damage_and_destroyed_triggers',
            ],
            zeroAttackersStatus: RuleKnowledgeStatus::Verified,
            zeroAttackersOutcome: 'end_battle_and_continue_to_final',
            attackCancellation: new AttackCancellationPolicy(
                RuleKnowledgeStatus::Unverified,
                null,
                null,
            ),
        );
    }

    public function putIntoPlay(): PutIntoPlayPolicy
    {
        return new PutIntoPlayPolicy(RuleKnowledgeStatus::Unverified, null, null, null);
    }

    public function talismanWarPassesToClose(): int
    {
        return 2;
    }

    /** DAR IMP abr-2026, 6.C, p. 12, y 7.3-7.4, p. 14: el jugador activo primero. */
    public function triggerPriorityHolder(): TriggerPriorityHolder
    {
        return TriggerPriorityHolder::ActivePlayerFirst;
    }

    /** ADR-2158 (Eder, 20-11-2026): Imperio se juega con las fases, ventanas y pasos de FX. */
    public function engineFamily(): GameFormat
    {
        return GameFormat::FuriaExtendido;
    }

    /** DAR IMP abr-2026, 4.3, p. 7: una mano con cero o un Oro se puede mostrar para un Mulligan gratuito. */
    public function freeMulliganMaxGold(): ?int
    {
        return 1;
    }

    /** ADR-2162: una carta de Imperio sin habilidad cuenta como automatizada y se juega sin catálogo. */
    public function playsCardsWithoutAbility(): bool
    {
        return true;
    }
}
