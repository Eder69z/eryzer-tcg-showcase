<?php

namespace App\Domain\Game\Enums;

enum ConditionType: string
{
    case ControllerIsActivePlayer = 'controller_is_active_player';
    case PhaseIs = 'phase_is';
    case StepIs = 'step_is';
    case SourceZoneIs = 'source_zone_is';
    case OncePerTurn = 'once_per_turn';
    case ControlsRace = 'controls_race';
    case ControlsOnlyRace = 'controls_only_race';
    case ControlsMinimumGold = 'controls_minimum_gold';
    case ControlsMaximumGold = 'controls_maximum_gold';
    case ControlsFewerGoldThanOpponent = 'controls_fewer_gold_than_opponent';
    case ControlsNoMoreGoldThanOpponent = 'controls_no_more_gold_than_opponent';
    case DidNotPutGoldThisTurn = 'did_not_put_gold_this_turn';
    case OpponentAttackedLastTurn = 'opponent_attacked_last_turn';
    case ImperioActivatedTiming = 'imperio_activated_timing';
    case DamageOpportunityHeld = 'damage_opportunity_held';
    case OpponentCemeteryNotEmpty = 'opponent_cemetery_not_empty';
    case QueryHasCards = 'query_has_cards';
    case QueryHasNoCards = 'query_has_no_cards';
    case ControllerHandAtMost = 'controller_hand_at_most';
    case BearerDealtDamageThisTurn = 'bearer_dealt_damage_this_turn';
    case SourceAttackedThisTurn = 'source_attacked_this_turn';
    // Guardia Real IMP (ADR-2182): "si no fue declarado atacante este turno".
    case SourceNotAttackedThisTurn = 'source_not_attacked_this_turn';
    // Jasón ("si entró en juego este turno"): la fuente entró en juego en este turno bajo su controlador.
    case SourceEnteredThisTurn = 'source_entered_this_turn';
    case SourceDealtDamageThisTurn = 'source_dealt_damage_this_turn';
    case BearerDidNotAttackLastOwnTurn = 'bearer_did_not_attack_last_own_turn';
    // Keshalyi IMP (tanda 11): "si jugaste otro Aliado" este turno (no la propia fuente).
    case ControllerPlayedOtherCardThisTurn = 'controller_played_other_card_this_turn';
    // Marcha sobre Versalles IMP ("si tu oponente puso más de un Oro en juego este turno"; ADR-2213):
    // Oros que el oponente puso en juego en este turno (jugados o por efecto), `count` como mínimo.
    case OpponentPutGoldThisTurnAtLeast = 'opponent_put_gold_this_turn_at_least';
    // Espíritu de la Máquina IMP («si no es tu primer turno», ADR-2468): mismo criterio que Rómulo y Remo (turno ≥ 3).
    case NotControllerFirstTurn = 'not_controller_first_turn';
}
