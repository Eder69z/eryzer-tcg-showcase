<?php

namespace App\Domain\Game\Rules;

use App\Domain\Game\Data\CanonicalGameEvent;
use App\Domain\Game\Data\TriggerDefinition;
use App\Domain\Game\Data\TriggerInstance;
use App\Domain\Game\Enums\CanonicalEventType;

final class TriggerCollector
{
    private const SOURCE_SCOPED_EVENTS = [
        CanonicalEventType::CardEnteredPlay,
        CanonicalEventType::AttackerDeclared,
        CanonicalEventType::BlockerDeclared,
        CanonicalEventType::AttackerNotBlocked,
        CanonicalEventType::CombatDamageDealt,
        CanonicalEventType::DirectDamageDealt,
        CanonicalEventType::CardDestroyed,
        CanonicalEventType::GoldPaid,
        CanonicalEventType::CardMilled,
        CanonicalEventType::CardBanished,
        CanonicalEventType::CardPutInCemetery,
        CanonicalEventType::CardLeftPlay,
        CanonicalEventType::ActionAnnulled,
        CanonicalEventType::AbilityCancelled,
        CanonicalEventType::CardPlayed,
        CanonicalEventType::CardDiscarded,
    ];

    /**
     * Collection only discovers candidates. Target selection, conditions and
     * ordering remain separate ruleset stages.
     *
     * @param  list<array{instance_id:string,controller_player_id:string,zone:string,bearer_instance_id?:string,definitions:list<TriggerDefinition>}>  $sources
     * @return list<TriggerInstance>
     */
    public function collect(CanonicalGameEvent $event, array $sources): array
    {
        // Una carta que "se resuelve sin efecto" (El Caleuche) no dispara su
        // propia habilidad de resolución: el DAR trata ese resultado como
        // "resuelta sin efecto en el estado de juego" (glosario "Resolver"),
        // así que ninguna habilidad propia de la carta puede activarse por
        // esta resolución puntual.
        if ($event->type === CanonicalEventType::CardResolved
            && (bool) ($event->publicPayload['resolved_without_effect'] ?? false)) {
            return [];
        }

        // Danza de Dragones (ADR-2477): el efecto prevenido de un Talismán es su propia habilidad de
        // resolución; sólo se descartan las definiciones de esa misma carta.
        $preventedSource = $event->type === CanonicalEventType::CardResolved
            && (bool) ($event->publicPayload['effect_prevented'] ?? false)
            ? (string) $event->sourceInstanceId : null;

        $instances = [];
        $limited = [];

        foreach ($sources as $source) {
            if ($preventedSource !== null && (string) $source['instance_id'] === $preventedSource) {
                continue;
            }
            foreach ($source['definitions'] as $definition) {
                if ($definition->eventType !== $event->type
                    || array_intersect((array) ($source['ability_zones'] ?? [$source['zone']]), $definition->sourceZones) === []
                    || ! $this->isTriggerSource($event, $definition, $source['instance_id'], (string) ($source['bearer_instance_id'] ?? ''), (string) $source['controller_player_id'])
                    || ! $this->eventMatches($event, $definition, (string) $source['controller_player_id'], $source['instance_id'])) {
                    continue;
                }
                // "Sólo puedes utilizar la habilidad de un Dante por turno": con dos
                // copias en juego y un mismo evento, sólo la primera se dispara.
                if ($definition->oncePerTurnAbilityId !== null) {
                    $limitKey = ($definition->oncePerTurnScope === 'source_instance' ? $source['instance_id'] : $source['controller_player_id']).'|'.$definition->oncePerTurnAbilityId;
                    if (isset($limited[$limitKey])) {
                        continue;
                    }
                    $limited[$limitKey] = true;
                }

                $identity = implode('|', [
                    $event->clientActionId,
                    $event->stateVersion,
                    $event->type->value,
                    $event->sourceInstanceId ?? '',
                    hash('sha256', json_encode($event->publicPayload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)),
                    $source['instance_id'],
                    $definition->id,
                    $definition->definitionHash,
                ]);
                $instances[] = new TriggerInstance(
                    id: hash('sha256', $identity),
                    definitionId: $definition->id,
                    definitionHash: $definition->definitionHash,
                    rulesRevision: $definition->rulesRevision,
                    sourceInstanceId: $source['instance_id'],
                    controllerPlayerId: $source['controller_player_id'],
                    sourceStateVersion: $event->stateVersion,
                    optional: $definition->optional,
                    triggeringEvent: $event,
                    effectDefinitionId: $definition->effectDefinitionId,
                    effectVersionId: $definition->effectVersionId,
                    oncePerTurnAbilityId: $definition->oncePerTurnAbilityId,
                    oncePerTurnScope: $definition->oncePerTurnScope,
                    maxUsesPerTurn: $definition->maxUsesPerTurn,
                    sharedAnnounceAbilityId: $definition->sharedAnnounceAbilityId,
                );
            }
        }

        return $instances;
    }

    private function isTriggerSource(CanonicalGameEvent $event, TriggerDefinition $definition, string $instanceId, string $bearerId = '', string $controllerId = ''): bool
    {
        if (! in_array($event->type, self::SOURCE_SCOPED_EVENTS, true)) {
            return true;
        }
        // Un bloqueador que detiene a varios atacantes (Benkei) bloquea una sola vez:
        // los eventos extra por atacante sólo valen para "cuando sea bloqueado".
        if ($event->type === CanonicalEventType::BlockerDeclared
            && (bool) ($event->publicPayload['repeat_for_blocked_attacker'] ?? false)
            && ! $definition->reactsAsBlockedAttacker
            && ! $definition->reactsAsControlledBlockedAttacker
            && ! $definition->reactsAsBlockedBearer) {
            return false;
        }
        // Flail ("Cuando el portador sea bloqueado"): el atacante bloqueado es el portador del Arma.
        if ($definition->reactsAsBlockedBearer) {
            return $event->type === CanonicalEventType::BlockerDeclared
                && $bearerId !== ''
                && ($event->publicPayload['attacker_instance_id'] ?? null) === $bearerId;
        }
        // Each-Uisge ("Cuando un Aliado Bestia que controles sea bloqueado"): el
        // atacante bloqueado es de quien controla la fuente; la Raza la filtra
        // `event_requirements.attacker_race`.
        if ($definition->reactsAsControlledBlockedAttacker) {
            return $event->type === CanonicalEventType::BlockerDeclared
                && $controllerId !== ''
                && ($event->publicPayload['attacker_controller_player_id'] ?? null) === $controllerId;
        }
        // "Cuando un Aliado que controles bloquee" (Dante): sólo las cartas de quien
        // bloquea; las del atacante también reciben el evento por Each-Uisge.
        if ($event->type === CanonicalEventType::BlockerDeclared
            && ! $definition->reactsAsBlockedAttacker
            && $controllerId !== ''
            && $controllerId !== $event->actorId) {
            return false;
        }
        // "Cuando el portador ataca": la fuente es el Arma, el evento lo origina su portador.
        if ($definition->reactsAsAttachedWeapon) {
            return $bearerId !== '' && $event->sourceInstanceId === $bearerId;
        }
        // "Cuando sea bloqueado": la fuente es el atacante bloqueado, no la carta
        // que origina el evento (el bloqueador).
        if ($definition->reactsAsBlockedAttacker) {
            return $event->type === CanonicalEventType::BlockerDeclared
                && ($event->publicPayload['attacker_instance_id'] ?? null) === $instanceId;
        }

        if ($definition->excludesSource && $event->sourceInstanceId === $instanceId) {
            return false;
        }

        return $definition->reactsToControlledAllies || $event->sourceInstanceId === $instanceId;
    }

    private function eventMatches(
        CanonicalGameEvent $event,
        TriggerDefinition $definition,
        string $sourceControllerId,
        string $sourceInstanceId,
    ): bool {
        // Los Botar de combate por cada Aliado causante (`MilledEventFactory::combatPerCard`)
        // sólo existen para "por una carta oponente de coste N o más" (Ethelgiva); el
        // resto de "cuando Botes" (Helena, Fergus Mac Roich) ya ve el evento agregado.
        if ((bool) ($event->publicPayload['combat_per_card'] ?? false)
            && ! array_key_exists('milled_by_opponent_card_cost_at_least', $definition->eventRequirements)) {
            return false;
        }
        foreach ($definition->eventRequirements as $field => $allowed) {
            // `milled_by_opponent_card_cost_at_least` (Abadesa Ethelgiva, "Cuando botes
            // cartas por una carta oponente de coste 2 o más"): Botó el controlador de la
            // fuente, por una carta del rival de coste impreso ≥ [mínimo]. En combate
            // vale el evento de cada Aliado causante, no el agregado (Eder 06-11-2026).
            if ($field === 'milled_by_opponent_card_cost_at_least') {
                $cost = $event->publicPayload['cause_card_printed_cost'] ?? null;
                $causeController = (string) ($event->publicPayload['cause_card_controller_id'] ?? '');
                if (($event->publicPayload['milled_player_id'] ?? '') !== $sourceControllerId
                    || ((bool) ($event->publicPayload['combat'] ?? false) && ! (bool) ($event->publicPayload['combat_per_card'] ?? false))
                    || $causeController === '' || $causeController === $sourceControllerId
                    || ! is_int($cost) || $cost < (int) (((array) $allowed)[0] ?? PHP_INT_MAX)) {
                    return false;
                }

                continue;
            }
            // `milled_includes_source` (Visión de Enoc IMP, ADR-2454, «Cuando Botes esta carta por daño»): la
            // propia fuente está entre las cartas Botadas (daño Directo o de combate; Botar siempre es daño).
            if ($field === 'milled_includes_source') {
                if (! in_array($sourceInstanceId, array_map('strval', (array) ($event->publicPayload['milled_instance_ids'] ?? [])), true)) {
                    return false;
                }

                continue;
            }
            // `milled_by_ally_race` (Agamenón, "cuando tu oponente Bote cartas por la habilidad
            // de un Aliado Guerrero"): Botar por habilidad cuya fuente era un Aliado de esa Raza.
            if ($field === 'milled_by_ally_race') {
                $race = (string) ($event->publicPayload['cause_ally_race'] ?? '');
                if (! (bool) ($event->publicPayload['by_ability'] ?? false) || $race === ''
                    || ! in_array($race, array_map(fn (mixed $allowedRace): string => mb_strtolower((string) $allowedRace), (array) $allowed), true)) {
                    return false;
                }

                continue;
            }
            // `self_or_source_name_concordance` (Gran Ejército Pagano, "cuando este
            // Aliado o un *Paganos* haga daño"): lo originó la propia fuente o una
            // carta cuyo Nombre concuerda (DAR FX 4.9) con alguna palabra de la lista.
            if ($field === 'self_or_source_name_concordance') {
                if (! in_array($sourceInstanceId, $this->eventSourceIds($event), true)
                    && ! $this->anyNameConcords((array) ($event->publicPayload['source_names'] ?? []), (array) $allowed)) {
                    return false;
                }

                continue;
            }
            // `entered_name_concordance` (Samurái Nakamura, "cuando otro Aliado
            // *Samurái* entre en juego"): el Nombre de la carta que entró concuerda
            // (DAR FX 4.9) con alguna palabra de la lista.
            if ($field === 'entered_name_concordance') {
                if (! $this->anyNameConcords([(string) ($event->publicPayload['entered_name'] ?? '')], (array) $allowed)) {
                    return false;
                }

                continue;
            }
            // `entered_race_any` (Cúscraid, "cuando este u otro Aliado Guerrero entra
            // en juego"): la Raza vigente (normalizada) del que entró está en la lista.
            if ($field === 'entered_race_any') {
                if (! in_array((string) ($event->publicPayload['entered_race'] ?? ''), (array) $allowed, true)) {
                    return false;
                }

                continue;
            }
            // `self_or_entered_min_strength` (Fucanlong, "cuando este Aliado o un
            // Aliado de Fuerza 4 o más entre en juego"): entró la propia fuente o
            // la Fuerza efectiva al entrar del que entró llega al [mínimo].
            // Murasakiiro No Oni ("Cuando un Aliado *Oni* que controles salga del juego").
            // Nanigata ("Si el portador es un *Samurái*, cuando ataca"): el Nombre
            // del atacante declarado concuerda (DAR FX 4.9) con alguna palabra.
            // Minotauro ("Cuando otro Aliado Bestia que controles sea bloqueado"): el atacante
            // bloqueado no es la propia fuente.
            if ($field === 'attacker_is_not_source') {
                if ((string) ($event->publicPayload['attacker_instance_id'] ?? '') === $sourceInstanceId) {
                    return false;
                }

                continue;
            }
            if ($field === 'attacker_name_concordance') {
                if (! $this->anyNameConcords([(string) ($event->publicPayload['attacker_name'] ?? '')], (array) $allowed)) {
                    return false;
                }

                continue;
            }
            if ($field === 'left_name_concordance') {
                if (! $this->anyNameConcords([(string) ($event->publicPayload['left_name'] ?? '')], (array) $allowed)) {
                    return false;
                }

                continue;
            }
            // `entered_min_printed_cost` (Zâna IMP, ADR-2201: "cuando esta u otra carta de coste 1 o
            // más entre en juego"): el coste impreso de la que entró llega al mínimo.
            if ($field === 'entered_min_printed_cost') {
                if ((int) ($event->publicPayload['entered_printed_cost'] ?? 0) < (int) (((array) $allowed)[0] ?? PHP_INT_MAX)) {
                    return false;
                }

                continue;
            }
            if ($field === 'self_or_entered_min_strength') {
                if ($event->sourceInstanceId !== $sourceInstanceId
                    && (int) ($event->publicPayload['entered_strength'] ?? 0) < (int) (((array) $allowed)[0] ?? PHP_INT_MAX)) {
                    return false;
                }

                continue;
            }
            // `source_trait_any` (Arthur, "cuando este u otro Aliado Caballero o
            // Héroe Épico haga daño"): alguna Raza o Título de quien originó el
            // evento está en la lista (ambos lados ya normalizados).
            if ($field === 'source_trait_any') {
                if (array_intersect((array) ($event->publicPayload['source_traits'] ?? []), (array) $allowed) === []) {
                    return false;
                }

                continue;
            }
            // `step_dealers_trait_at_least` (Jerjes I, "Cuando dos o más Aliados Sombra hagan
            // daño"): {rasgo normalizado: mínimo} de Aliados distintos que hicieron daño en el
            // mismo paso; dispara una sola vez, con el primer evento de daño del paso.
            if ($field === 'step_dealers_trait_at_least') {
                if ((int) ($event->publicPayload['damage_index'] ?? -1) !== 0) {
                    return false;
                }
                $counts = (array) ($event->publicPayload['step_dealer_trait_counts'] ?? []);
                foreach ((array) $allowed as $trait => $minimum) {
                    if ((int) ($counts[$trait] ?? 0) < (int) $minimum) {
                        return false;
                    }
                }

                continue;
            }
            // `other_attackers_race_at_least` (Paganos, "cuando ataca junto a dos o
            // más Aliados Bárbaro"): {raza normalizada: mínimo} contado entre los
            // OTROS atacantes de la misma declaración.
            if ($field === 'other_attackers_race_at_least') {
                $races = array_count_values((array) ($event->publicPayload['other_attacker_races'] ?? []));
                foreach ((array) $allowed as $race => $minimum) {
                    if (($races[$race] ?? 0) < (int) $minimum) {
                        return false;
                    }
                }

                continue;
            }
            // `other_attackers_at_least` (Mongke Kan, "cuando ataca junto a dos o
            // más Aliados", `JUNTO_A(N)`): [mínimo] de OTROS atacantes de la misma
            // declaración, de cualquier Raza.
            // `first_attacker_of_declaration` (Guardia Gozosa, "Cuando ataques con tres o más
            // Aliados"): la declaración dispara una sola vez, con el evento de su primer atacante.
            if ($field === 'first_attacker_of_declaration') {
                if ((int) ($event->publicPayload['declaration_index'] ?? 0) !== 0) {
                    return false;
                }

                continue;
            }
            if ($field === 'other_attackers_at_least') {
                if ((int) ($event->publicPayload['declared_attacker_count'] ?? 0) - 1 < (int) (((array) $allowed)[0] ?? PHP_INT_MAX)) {
                    return false;
                }

                continue;
            }
            // `other_attackers_not_named_at_least` (Harald Hardrada, "junto a otro
            // Aliado, que no sea *Harald Hardrada*"): {"names": [...], "minimum": N}
            // OTROS atacantes de la misma declaración cuyo Nombre no concuerda
            // (DAR FX 4.9) con ninguno de esos nombres.
            if ($field === 'other_attackers_not_named_at_least') {
                $names = (array) (((array) $allowed)['names'] ?? []);
                $count = collect((array) ($event->publicPayload['other_attacker_names'] ?? []))
                    ->reject(fn ($name): bool => $this->anyNameConcords([(string) $name], $names))
                    ->count();
                if ($count < (int) (((array) $allowed)['minimum'] ?? PHP_INT_MAX)) {
                    return false;
                }

                continue;
            }
            // `other_attackers_named_at_least` (Caballero Templario, "junto a otro
            // *Caballero Templario*"): el contrario del anterior, OTROS atacantes de
            // la misma declaración cuyo Nombre SÍ concuerda (DAR FX 4.9).
            if ($field === 'other_attackers_named_at_least') {
                $names = (array) (((array) $allowed)['names'] ?? []);
                $count = collect((array) ($event->publicPayload['other_attacker_names'] ?? []))
                    ->filter(fn ($name): bool => $this->anyNameConcords([(string) $name], $names))
                    ->count();
                if ($count < (int) (((array) $allowed)['minimum'] ?? PHP_INT_MAX)) {
                    return false;
                }

                continue;
            }
            // `shuffled_count_at_least` (Futsunushi, "Bota esa misma cantidad menos
            // una"): con menos de [mínimo] cartas Barajadas no habría nada que hacer.
            if ($field === 'shuffled_count_at_least') {
                if ((int) ($event->publicPayload['shuffled_count'] ?? 0) < (int) (((array) $allowed)[0] ?? PHP_INT_MAX)) {
                    return false;
                }

                continue;
            }
            // `milled_count_at_least` (Takigawa Kazumasu, "Bote tres o más cartas por
            // una habilidad"): cuenta un solo Botar, no lo acumulado en el turno.
            if ($field === 'milled_count_at_least') {
                if ((int) ($event->publicPayload['milled_count'] ?? 0) < (int) (((array) $allowed)[0] ?? PHP_INT_MAX)) {
                    return false;
                }

                continue;
            }
            // `printed_cost_at_most` (Cuerno de Gugalanna, "un Aliado de coste 1 o
            // menos ... sea Destruido"): coste impreso de la carta del evento; un
            // coste no numérico (o desconocido) no cuenta como "N o menos".
            if ($field === 'printed_cost_at_most') {
                $cost = $event->publicPayload['printed_cost'] ?? null;
                if (! is_int($cost) || $cost > (int) (((array) $allowed)[0] ?? -1)) {
                    return false;
                }

                continue;
            }
            // `printed_cost_at_least` (Merlín Ambrosius, "un Talismán de coste 2 o más"):
            // coste impreso de la carta del evento; uno no numérico no cuenta.
            if ($field === 'printed_cost_at_least') {
                $cost = $event->publicPayload['printed_cost'] ?? null;
                if (! is_int($cost) || $cost < (int) (((array) $allowed)[0] ?? PHP_INT_MAX)) {
                    return false;
                }

                continue;
            }
            // `paid_for_card_printed_cost_at_least` (Stonehenge, "cuando uses ese Oro
            // para pagar una carta de coste 3 o más"): coste impreso de la carta pagada.
            if ($field === 'paid_for_card_printed_cost_at_least') {
                if ((int) ($event->publicPayload['paid_for_card_printed_cost'] ?? 0) < (int) (((array) $allowed)[0] ?? PHP_INT_MAX)) {
                    return false;
                }

                continue;
            }
            // `owner_is_controller` (Fu Manchu, "puesto en TU Destierro"): el dueño
            // de la carta del evento es el controlador de la fuente del disparador.
            // `actor_is_controller` (Nuevos Horizontes, "un Aliado que CONTROLES haga
            // daño"): quien origina el evento es el controlador de la fuente.
            $actual = match ($field) {
                'actor_is_opponent' => $event->actorId !== $sourceControllerId,
                // Invunche, Hanuch IMP ("cuando busques cartas en el Castillo oponente"): el dueño del
                // Castillo buscado (`CardsSearched.castle_owner_player_id`) no es el controlador de la fuente.
                'castle_owner_is_opponent' => isset($event->publicPayload['castle_owner_player_id'])
                    && (string) $event->publicPayload['castle_owner_player_id'] !== $sourceControllerId,
                // Hidra y Merodeador: la disparada "fuera a salir del juego" ya ocurrió al declarar la causa.
                'would_leave_handled' => ($event->publicPayload['would_leave_handled'] ?? false) === true,
                // Locura de Fuego: la salida la reemplazó un efecto de esta misma fuente.
                'leave_replaced_by_source' => (string) ($event->publicPayload['leave_replaced_by'] ?? '') === $sourceInstanceId,
                'actor_is_controller' => $event->actorId === $sourceControllerId,
                // Piton y Tlilcoatl ("Descarte una carta por la habilidad de un Aliado Dragón"):
                // alguna Raza del Aliado cuya habilidad causó el Descarte (`cause_ally_races`).
                'cause_ally_race' => collect((array) ($event->publicPayload['cause_ally_races'] ?? []))
                    ->first(fn (mixed $race): bool => in_array($race, (array) $allowed, true)),
                // Yelmo de Jaguar ("Cuando el portador sea Destruido"): evento del Arma que
                // siguió a un portador Destruido.
                'bearer_destroyed' => ($event->publicPayload['bearer_destroyed'] ?? false) === true,
                // Nammu ("Cuando salga del juego por una carta oponente"): el combate
                // siempre lo causa un Aliado rival, ataque o bloquee (Eder 2026-10-28),
                // aunque el actor del evento sea el jugador atacante.
                'caused_by_opponent_card' => ($event->publicPayload['cause'] ?? null) === 'force_comparison'
                    || $event->actorId !== $sourceControllerId,
                // Daimyo Corrupto ("Cuando salga del juego por un Aliado oponente",
                // Eder 02-11-2026): el combate con un Aliado rival o la habilidad
                // de un Aliado rival; no sus Talismanes, Armas, Tótems ni Oros.
                'caused_by_opponent_ally' => ($event->publicPayload['cause'] ?? null) === 'force_comparison'
                    || (($event->publicPayload['cause_source_is_ally'] ?? false) === true
                        && (string) ($event->publicPayload['cause_source_controller_id'] ?? '') !== ''
                        && $event->publicPayload['cause_source_controller_id'] !== $sourceControllerId),
                // Lagertha y Freya ("cuando haga daño DE COMBATE"): `dealt_damage`
                // reúne combate y Directo; esto deja fuera el Botar Directo.
                'combat_damage' => $event->type === CanonicalEventType::CombatDamageDealt,
                'owner_is_controller' => (string) ($event->publicPayload['owner_player_id'] ?? '') === $sourceControllerId,
                // Reina Ana IMP ("Cuando sea Barajado de tu mano"): la carta Barajada es la fuente.
                'shuffled_card_is_source' => (string) ($event->publicPayload['card_instance_id'] ?? '') === $sourceInstanceId,
                // Oda Nobunaga ("cuando un Aliado que CONTROLES sea Destruido"): quien
                // controlaba la carta del evento justo antes es el controlador de la fuente.
                'controlled_by_controller' => (string) ($event->publicPayload['controller_player_id'] ?? '') === $sourceControllerId,
                // Altar del Festín ("cuando tu oponente anule una de tus cartas").
                'annulled_by_opponent' => ($event->publicPayload['annulled_by_player_id'] ?? '') !== ''
                    && $event->publicPayload['annulled_by_player_id'] !== $sourceControllerId,
                // Don de Gaia ("Si un Aliado fue Anulado de esta manera"): la Anuló la propia fuente.
                'annulled_by_source' => ($event->publicPayload['annulled_by_instance_id'] ?? '') === $sourceInstanceId,
                // Reloj de Cronos ("una carta pagada con este Oro sea Anulada"): la fuente
                // es uno de los Oros físicos que pagaron la carta Anulada.
                'paid_with_source' => in_array($sourceInstanceId, array_map('strval', (array) ($event->publicPayload['paid_gold_instance_ids'] ?? [])), true),
                // Helena ("Cuando tu oponente Bote cartas"): el Castillo que Botó es del rival.
                // Adapa ("bajo tu control") y Don Quijote y Rocinante ("bajo el
                // control de tu oponente"): bando del controlador de la carta que entró.
                'entered_by' => ($event->publicPayload['entered_controller_player_id'] ?? null) === null
                    ? null
                    : ($event->publicPayload['entered_controller_player_id'] === $sourceControllerId ? 'controller' : 'opponent'),
                // Ayar Cachi ("un Aliado sea Agrupado o se mueva de TU Línea de Defensa a
                // TU Línea de Ataque"): Agrupar vale en cualquier bando; mover a Ataque,
                // sólo en las Líneas del controlador de la fuente.
                'line_move' => match ($event->publicPayload['movement'] ?? null) {
                    'regrouped' => 'regrouped',
                    'to_attack' => ($event->publicPayload['controller_player_id'] ?? null) === $sourceControllerId ? 'to_attack_own' : 'to_attack_opponent',
                    default => null,
                },
                'milled_player_is_opponent' => ($event->publicPayload['milled_player_id'] ?? '') !== ''
                    && $event->publicPayload['milled_player_id'] !== $sourceControllerId,
                // Hestia ("Cuando Botes cartas por un Talismán o habilidad oponente"): Botó el
                // controlador de la fuente, fuera del combate, por una carta del rival.
                'milled_by_opponent_effect' => ($event->publicPayload['milled_player_id'] ?? '') === $sourceControllerId
                    && ! (bool) ($event->publicPayload['combat'] ?? false)
                    && (string) ($event->publicPayload['cause_card_controller_id'] ?? '') !== ''
                    && (string) $event->publicPayload['cause_card_controller_id'] !== $sourceControllerId,
                // Carman ("Cuando tu oponente Destierre cartas de la parte superior de su Castillo").
                'banished_player_is_opponent' => ($event->publicPayload['banished_player_id'] ?? '') !== ''
                    && $event->publicPayload['banished_player_id'] !== $sourceControllerId,
                default => $event->publicPayload[$field] ?? null,
            };
            if (! in_array($actual, (array) $allowed, true)) {
                return false;
            }
        }

        return true;
    }

    /** @return list<string> */
    private function eventSourceIds(CanonicalGameEvent $event): array
    {
        $ids = array_map('strval', (array) ($event->publicPayload['source_instance_ids'] ?? []));
        if ($event->sourceInstanceId !== null) {
            $ids[] = $event->sourceInstanceId;
        }

        return $ids;
    }

    /**
     * @param  list<mixed>  $names
     * @param  list<mixed>  $words
     */
    private function anyNameConcords(array $names, array $words): bool
    {
        foreach ($names as $name) {
            foreach ($words as $word) {
                if (CatalogCastleSearchChoice::nameConcords((string) $name, (string) $word)) {
                    return true;
                }
            }
        }

        return false;
    }
}
