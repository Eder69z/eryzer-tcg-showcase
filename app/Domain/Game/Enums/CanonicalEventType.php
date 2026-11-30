<?php

namespace App\Domain\Game\Enums;

enum CanonicalEventType: string
{
    case ActionAccepted = 'action_accepted';
    case TurnStarted = 'turn_started';
    case PhaseStarted = 'phase_started';
    case StepStarted = 'step_started';
    case CardPlayIntent = 'card_play_intent';
    case CostDetermined = 'cost_determined';
    case CostPaid = 'cost_paid';
    // DAR FX 6.1 paso C: la carta "se considera jugada" (también si luego la Anulan).
    case CardPlayed = 'card_played';
    case CardAnnounced = 'card_announced';
    case CardResolved = 'card_resolved';
    case CardPutIntoPlay = 'card_put_into_play';
    case CardEnteredPlay = 'card_entered_play';
    case CardLeftPlay = 'card_left_play';
    case CardMovedZone = 'card_moved_zone';
    // Cuerno de Gugalanna ("Cuando un Talismán sea puesto en tu Cementerio"):
    // una carta llega a un Cementerio desde cualquier zona y por cualquier causa.
    case CardPutInCemetery = 'card_put_in_cemetery';
    case CardDestroyed = 'card_destroyed';
    case CardBanished = 'card_banished';
    case CardShuffled = 'card_shuffled';
    case CardDrawn = 'card_drawn';
    case CardMilled = 'card_milled';
    case CardDiscarded = 'card_discarded';
    case CardsSearched = 'cards_searched';
    case CardsRevealed = 'cards_revealed';
    case AbilityActivated = 'ability_activated';
    case AbilityTriggered = 'ability_triggered';
    case AbilityResolved = 'ability_resolved';
    case ActionAnnulled = 'action_annulled';
    case AbilityCancelled = 'ability_cancelled';
    case EffectPrevented = 'effect_prevented';
    case AttackerDeclared = 'attacker_declared';
    case BlockerDeclared = 'blocker_declared';
    // Haki: al terminar la Declaración (Asignación) de Bloqueo, cada atacante
    // que ningún Aliado bloqueó (DAR FX p.23 paso 2b; 8.16).
    case AttackerNotBlocked = 'attacker_not_blocked';
    case DamageAssigned = 'damage_assigned';
    case CombatDamageDealt = 'combat_damage_dealt';
    case DirectDamageDealt = 'direct_damage_dealt';
    case StrengthChanged = 'strength_changed';
    case AbilityLost = 'ability_lost';
    case AbilityGained = 'ability_gained';
    case ControlChanged = 'control_changed';
    case GoldGenerated = 'gold_generated';
    case GoldPut = 'gold_put';
    case GoldPaid = 'gold_paid';
    // Hachiman: un Oro pagado vuelve a la Reserva por la habilidad de un Aliado.
    case GoldRegrouped = 'gold_regrouped';
    // Ayar Cachi: un Aliado se Agrupa o pasa de la Línea de Defensa a la de Ataque
    // por la habilidad de una carta (`AllyLineMovedEventFactory`).
    case AllyLineMoved = 'ally_line_moved';
    // Shuar ("Cuando porte un Arma"): un Arma pasa a ser portada por un Aliado
    // (`WeaponAttachedEventFactory`).
    case WeaponAttached = 'weapon_attached';
    // Carman ("Cuando tu oponente Destierre cartas de la parte superior de su
    // Castillo"): un evento por acción que Destierra cartas del tope de un
    // Castillo (`CastleTopBanishedEventFactory`).
    case CastleTopBanished = 'castle_top_banished';
    case TurnEnded = 'turn_ended';
    case PhaseEnded = 'phase_ended';
}
