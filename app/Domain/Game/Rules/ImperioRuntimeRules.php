<?php

namespace App\Domain\Game\Rules;

use App\Domain\Game\Data\CanonicalGameEvent;
use App\Domain\Game\Enums\CanonicalEventType;
use App\Support\TextNormalizer;

final class ImperioRuntimeRules
{
    private CardPlayCostRegistry $catalogCosts;

    private CostEngine $costs;

    private EffectExpirationPolicy $expiration;

    private FormatRuleSetRegistry $ruleSets;

    public function __construct(

        ?CostEngine $costs = null,
        ?EffectExpirationPolicy $expiration = null,

        ?CardPlayCostRegistry $catalogCosts = null,
        ?FormatRuleSetRegistry $ruleSets = null,
    ) {
        $this->ruleSets = $ruleSets ?? new FormatRuleSetRegistry;

        $this->costs = $costs ?? new CostEngine;
        $this->expiration = $expiration ?? new EffectExpirationPolicy;

        $this->catalogCosts = $catalogCosts ?? new CardPlayCostRegistry;
    }

    /**
     * "Oro menos" (DAR Imperio abril-2026, sección 6.B2): cuántos Oros
     * físicos menos hay que pagar para jugar esta carta o responder con
     * ella. No modifica su "coste" (ver cost()); sólo se resta al calcular
     * cuánto Oro se debe pagar.
     *
     * @param  array<string, mixed>  $card
     * @param  array<string, mixed>  $context
     */
    public function goldDiscount(array $card, array $context): int
    {
        $externalId = isset($card['external_id']) ? (string) $card['external_id'] : null;
        $discount = 0;

        return $discount;
    }

    /**
     * `additional_gold`: costes adicionales de jugarla (Teppo, Machu Pichu, Corona de Wessex)
     * ya sumados a `effective_cost`. No son Coste de Oro (DAR FX 8.9 p.27): quien compare
     * "de coste N" contra la carta jugada usa `effective_cost - additional_gold`.
     *
     * @param  array<string, mixed>  $card
     * @param  array<string, mixed>  $context
     * @return array{printed_cost:?int,effective_cost:?int,additional_gold:int,modifiers:array<int,array<string,mixed>>}
     */
    public function cost(array $card, array $context): array
    {
        $cost = $this->costBreakdown($card, $context);
        // Gusano Rojo IMP (ADR-2201): "Sólo puedes ponerlo en juego si pagaste su coste impreso"
        // (decisión del supervisor 6, ADR-2199): exactamente el coste impreso en Oros. Sin pagar,
        // con reducción u Oros menos no se puede jugar; un coste adicional no cambia el coste
        // (ADR-2175), así que sí se puede pagar encima.
        if ($cost['effective_cost'] !== null && $cost['printed_cost'] !== null
            && (Imperio\ImperioPlayCatalog::play((string) ($card['master_slug'] ?? ''))['requires_printed_cost_paid'] ?? false) === true
            && $cost['printed_cost'] !== $cost['effective_cost'] - (int) $cost['additional_gold']) {
            $cost['effective_cost'] = null;
            $cost['printed_cost_not_paid'] = true;
        }

        return $cost;
    }

    /**
     * @param  array<string, mixed>  $card
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    private function costBreakdown(array $card, array $context): array
    {
        $printed = $this->numericCost($card['cost'] ?? null);
        if ($printed === null) {
            return ['printed_cost' => null, 'effective_cost' => null, 'additional_gold' => 0, 'modifiers' => []];
        }
        // Tribunal Eterno: "jugarla sin pagar su coste" (DAR FX 6.3.1); el impreso se conserva
        // y los costes adicionales (Corona de Wessex, Machu Pichu) se siguen pagando (DAR FX 8.9).
        if (($card['granted_free_play'] ?? false) === true) {
            $additional = $this->playSurcharge($card, (array) ($context['state'] ?? []), $context);

            return ['printed_cost' => $printed, 'effective_cost' => $additional, 'additional_gold' => $additional, 'modifiers' => $additional > 0
                ? [['id' => 'play_surcharge', 'amount' => $additional, 'source' => ['type' => 'card_effect']]] : []];
        }

        // Merlín Ambrosius ("El primer Talismán que juegues en tu Vigilia cuesta un Oro",
        // `COSTE_FIJADO`): el Coste de Oro pasa a ser 1 aunque el impreso sea 0, y las
        // reducciones parten de ese 1 (Eder 06-11-2026). No es una reducción: sigue
        // aunque `COSTE_NO_REDUCIBLE` bloquee las demás. Los adicionales se suman (DAR FX 6.1 B2).
        $fixed = $context['first_vigil_talisman_fixed_cost'] ?? null;
        $base = is_int($fixed) && VigilTalismanPlays::isTalisman((string) ($card['card_type'] ?? '')) ? $fixed : $printed;

        $eligible = [];
        if ($printed >= 3 && str_contains($this->normalize((string) ($card['card_type'] ?? '')), 'aliado')
            && (int) ($context['controlled_ally_cost_reduction'] ?? 0) > 0) {
            $eligible[] = [
                'id' => 'fx.calzada_del_gigante.ally_cost',
                'amount' => -(int) $context['controlled_ally_cost_reduction'],
                'source' => ['card' => 'Calzada del Gigante'],
            ];
        }
        // Nakano Takeko y Sláine: las Armas de su controlador, hasta el mínimo de 1 de `quote()`.
        if ($this->normalize((string) ($card['card_type'] ?? '')) === 'arma'
            && (int) ($context['controlled_weapon_cost_reduction'] ?? 0) > 0) {
            $eligible[] = [
                'id' => 'fx.controlled_weapon_cost',
                'amount' => -(int) $context['controlled_weapon_cost_reduction'],
                'source' => ['card' => 'Nakano Takeko / Sláine'],
            ];
        }
        // Cerbero Guardián: Aliados *Cerbero*, *Cancerbero* y *Cerby* de cualquier
        // jugador, un Oro por fuente en juego, hasta el mínimo de 1 de `quote()`.
        if (str_contains($this->normalize((string) ($card['card_type'] ?? '')), 'aliado')) {
            foreach ((array) ($context['ally_name_cost_reductions'] ?? []) as $reduction) {
                if (collect((array) ($reduction['name_concordances'] ?? []))->contains(
                    fn (string $word): bool => CatalogCastleSearchChoice::nameConcords((string) ($card['name'] ?? ''), $word),
                )) {
                    $eligible[] = [
                        'id' => 'fx.cerbero_guardian.ally_cost',
                        'amount' => -(int) ($reduction['amount'] ?? 0),
                        'source' => ['card' => 'Cerbero Guardián'],
                    ];
                }
            }
        }
        // Templo de Apsu: el permiso de jugarlo del Cementerio reduce su coste,
        // hasta el mínimo de 1 de `quote()` (DAR FX 6.1.3; `CemeteryPlayGrant`).
        if (($grantReduction = (int) ($card['granted_cost_reduction'] ?? 0)) > 0) {
            $eligible[] = [
                'id' => 'fx.cemetery_play_grant.cost',
                'amount' => -$grantReduction,
                'source' => ['card' => 'Templo de Apsu'],
            ];
        }
        // Machu Pichu: Tótems de coste 3 o más, hasta un mínimo de 2 (DAR FX 6.1.3).
        $totemReduction = min((int) ($context['totem_cost_reduction'] ?? 0), $printed - 2);
        if ($totemReduction > 0 && $this->normalize((string) ($card['card_type'] ?? '')) === 'totem') {
            $eligible[] = [
                'id' => 'fx.machu_pichu.totem_cost',
                'amount' => -$totemReduction,
                'source' => ['card' => 'Machu Pichu'],
            ];
        }
        $externalId = isset($card['external_id']) ? (string) $card['external_id'] : null;
        $masterSlug = isset($card['master_slug']) ? (string) $card['master_slug'] : null;
        $modifiers = array_merge(
            [],
            [],
            // Diluvio Universal (FX): mismo mecanismo que el lote Dragón de
            // arriba, pero resuelto por `master_slug` -ver
            // `CardPlayCostRegistry`, hermano de `ImperioDragonCostRegistry`
            // para cartas fuera de ese registro (frozen).
            $this->catalogCosts->modifiers($masterSlug),
        );

        // Kerana y Aife ("Si ..., puedes jugarlo sin pagar su coste", `JUGAR_SIN_PAGAR`, DAR FX
        // 6.3): con la condición cumplida no se paga el coste impreso; los costes adicionales
        // se conservan (DAR FX 8.9). No es una reducción: no la frena `COSTE_NO_REDUCIBLE`.
        foreach ($modifiers as $modifier) {
            if (($modifier['free_play'] ?? false) === true && $this->conditionMatches((array) ($modifier['condition'] ?? []), $context)) {
                $additional = $this->playSurcharge($card, (array) ($context['state'] ?? []), $context);

                return ['printed_cost' => $printed, 'effective_cost' => $additional, 'additional_gold' => $additional, 'modifiers' => array_merge(
                    [['id' => (string) $modifier['id'], 'amount' => -$printed, 'source' => $modifier['source'] ?? []]],
                    $additional > 0 ? [['id' => 'play_surcharge', 'amount' => $additional, 'source' => ['type' => 'card_effect']]] : [],
                )];
            }
        }
        $modifiers = array_values(array_filter($modifiers, fn (array $modifier): bool => ($modifier['free_play'] ?? false) !== true));

        $allowsZeroCost = false;
        // B1 (ADR-2158, punto 1): piso de "reduce" y "cuesta N Oros menos" según el formato
        // de la partida (`format_code` del contexto; sin él, FX). Los modificadores sin
        // `reduction_kind` (catálogo FX) no lo usan y conservan su piso de siempre.
        $floorPolicy = $this->ruleSets->forFormatCode(isset($context['format_code']) ? (string) $context['format_code'] : null)
            ->costReductionFloor();
        $kindFloor = null;
        $costsLess = [];
        foreach ($modifiers as $modifier) {
            if (! $this->conditionMatches((array) ($modifier['condition'] ?? []), $context)) {
                continue;
            }
            if (($floor = $floorPolicy->floorFor($modifier, $base)) !== null) {
                // "El mínimo es el menor indicado entre todas las reducciones" (DAR IMP pp. 30-31).
                $kindFloor = $kindFloor === null ? $floor : min($kindFloor, $floor);
            }
            // Salón de Freya (FX): su reducción no fija mínimo, así que puede
            // llegar a 0 (DAR FX agosto-2025, 6.1.3 p.19). Las que dicen "hasta
            // un mínimo de 1" (Diluvio, Purificar, Reanimar) siguen con el piso.
            $allowsZeroCost = $allowsZeroCost || ($modifier['allows_zero_cost'] ?? false) === true;

            // Esculpir Piedra: "por cada Aliado Bestia que controles".
            $amount = match (true) {
                isset($modifier['amount_from_controlled_race']) => $this->raceCount(
                    (array) ($context['controlled_races'] ?? []),
                    (string) $modifier['amount_from_controlled_race'],
                ) * (int) ($modifier['multiplier'] ?? 1),
                // Amergin: "por cada Aliado Caballero en tu Línea de Ataque".
                isset($modifier['amount_from_attack_line_race']) => $this->raceCount(
                    (array) ($context['controlled_attack_ally_races'] ?? []),
                    (string) $modifier['amount_from_attack_line_race'],
                ) * (int) ($modifier['multiplier'] ?? 1),
                // Ángel Metatrón (ADR-2328): «por cada otra carta que tengas en tu mano» = la mano sin la propia carta.
                ($modifier['amount_from_context'] ?? null) === 'viewer_other_hand_card_count' => max(0, (int) ($context['viewer_hand_count'] ?? 0)
                    - (($card['zone'] ?? 'hand') === 'hand' ? 1 : 0)) * (int) ($modifier['multiplier'] ?? 1),
                isset($modifier['amount_from_context']) => (int) ($context[(string) $modifier['amount_from_context']] ?? 0)
                    * (int) ($modifier['multiplier'] ?? 1),
                default => (int) ($modifier['amount'] ?? 0),
            };
            if ($floorPolicy->isCostsLess($modifier)) {
                // "Oros menos" (DAR IMP 6.B2, p. 12): no cambian el coste; se restan después.
                $costsLess[] = ['id' => $modifier['id'] ?? null, 'amount' => $amount, 'source' => $modifier['source'] ?? []];

                continue;
            }
            $eligible[] = [
                'id' => $modifier['id'] ?? null,
                'amount' => $amount,
                'source' => $modifier['source'] ?? [],
            ];
        }

        // Corona de Wessex (FX): "jugar cartas con ese nombre cuesta un Oro
        // adicional" -recargo dinámico por un nombre elegido en RUNTIME por
        // un jugador de este match puntual, no encaja en `CardPlayCostRegistry`
        // arriba (estático por `master_slug` conocido en deploy). Se lee
        // directo de `temporary_effects` (empujado por
        // `MatchStackResolver::nameACard()` al resolver Corona), comparado
        // contra el NOMBRE de la carta que se intenta jugar/pagar -no su
        // `master_slug`/`external_id`-, sin restricción de jugador (aplica a
        // cualquiera que juegue esa carta, confirmado con Eder 2026-09-26).
        // `expireBeginningOfTurnEffects()` poda estas entradas solo, mismo
        // mecanismo que la supresión de habilidad hermana.
        // Son `COSTE_ADICIONAL` (DAR FX 8.9 p.27-28): no modifican el Coste de Oro,
        // así que van aparte y se suman DESPUÉS del mínimo de las reducciones
        // (Nace Inglaterra 4 - 4 Aliados = mínimo 1, + 1 de Corona = 2; MCH-YU36Z89).
        $surcharges = [];
        foreach ($this->namedCardSurcharges($card, (array) ($context['state'] ?? [])) as $effect) {
            $surcharges[] = [
                'id' => $effect['id'] ?? null,
                'amount' => (int) ($effect['additional_gold'] ?? 0),
                'source' => ['type' => 'card_effect', 'card' => 'Corona de Wessex'],
            ];
        }
        // Machu Pichu: "Jugar Talismanes y Armas cuesta un Oro Adicional" (DAR FX 8.9);
        // mismo perfil `play_additional_gold` que Sigrid y Desierto Eterno.
        if (($typeSurcharge = $this->typeSurcharge($card, [], $context)) > 0) {
            $surcharges[] = [
                'id' => 'fx.machu_pichu.play_surcharge',
                'amount' => $typeSurcharge,
                'source' => ['type' => 'card_effect', 'card' => 'Machu Pichu'],
            ];
        }
        // Heracles Invencible y Arturo de Camelot X: "jugar Talismanes cuesta
        // dos Oros adicionales por el turno" (`add_play_surcharge`).
        if (($turnSurcharge = $this->typeSurcharge($card, (array) ($context['state'] ?? []), [])) > 0) {
            $surcharges[] = [
                'id' => 'fx.turn_type_play_surcharge',
                'amount' => $turnSurcharge,
                'source' => ['type' => 'card_effect', 'card' => 'Recargo del turno'],
            ];
        }

        // Ruinas del Juicio: "si tienen coste 1 o menos cuestan un Oro adicional" (DAR FX 8.9).
        if (($lowCostSurcharge = $this->lowCostSurcharge($card, $context)) > 0) {
            $surcharges[] = [
                'id' => 'fx.ruinas_del_juicio.low_cost_surcharge',
                'amount' => $lowCostSurcharge,
                'source' => ['type' => 'card_effect', 'card' => 'Ruinas del Juicio'],
            ];
        }
        // Ruinas del Juicio (`COSTE_NO_REDUCIBLE`): ninguna reducción para los tipos no exentos.
        if ($this->costReductionLocked($card, $context)) {
            $eligible = array_values(array_filter($eligible, static fn (array $modifier): bool => (int) $modifier['amount'] >= 0));
        }

        // DAR Imperio abril-2026, sección 6.B1: el mínimo de 1 Oro protege
        // contra una reducción excesiva por efectos ("hasta un mínimo de
        // 1"), pero una carta cuyo propio coste impreso ya es 0 (p. ej.
        // Tempilcahue) no está siendo reducida por ningún efecto y no debe
        // quedar forzada a costar 1 Oro.
        // Milena IMP ("reduciendo su coste en un Oro, hasta un mínimo de 0", ADR-2184): el permiso
        // de `CemeteryPlayGrant` trae su piso; vale como el de un modificador `reduce` (DAR IMP pp. 30-31).
        if (($card['granted_cost_reduction'] ?? 0) > 0 && is_numeric($card['granted_cost_minimum'] ?? null)) {
            $grantFloor = min($base, max(0, (int) $card['granted_cost_minimum']));
            $kindFloor = $kindFloor === null ? $grantFloor : min($kindFloor, $grantFloor);
        }
        $minimum = $allowsZeroCost ? 0 : min(1, $base);
        $quote = $this->costs->quote($base, $eligible, $kindFloor === null ? $minimum : min($minimum, $kindFloor));
        $effective = $quote->effectiveGold;
        $applied = array_map(static fn (array $modifier): array => [
            'id' => $modifier['id'],
            'amount' => $modifier['applied_amount'],
            'source' => $modifier['source'],
        ], $quote->modifiers);

        // Ulfhednar: "Las Armas jugadas en este Aliado reducen su coste en un Oro",
        // sin mínimo (DAR FX 6.1.3 p.19). Va después del piso de las demás
        // reducciones (Nakano Takeko conserva su "hasta un mínimo de 1"). Sólo
        // con el portador ya elegido; el tablero lo anticipa con `bearer_payments`.
        $bearerReduction = $this->normalize((string) ($card['card_type'] ?? '')) === 'arma'
            && isset($context['weapon_bearer_instance_id'])
            && ! $this->costReductionLocked($card, $context)
            ? (int) (((array) ($context['weapon_bearer_cost_reductions'] ?? []))[(string) $context['weapon_bearer_instance_id']] ?? 0)
            : 0;
        // Los recargos (Machu Pichu, Corona de Wessex) no son coste y no se reducen.
        $reducibleGold = $base + array_sum(array_filter(array_column($applied, 'amount'), static fn (int $amount): bool => $amount < 0));
        if ($bearerReduction > 0 && ($reduced = min($bearerReduction, $effective, max(0, $reducibleGold))) > 0) {
            $effective -= $reduced;
            $applied[] = ['id' => 'fx.ulfhednar.weapon_cost', 'amount' => -$reduced, 'source' => ['card' => 'Ulfhednar']];
        }
        $additionalGold = 0;
        foreach ($surcharges as $surcharge) {
            $effective += (int) $surcharge['amount'];
            $additionalGold += (int) $surcharge['amount'];
            $applied[] = $surcharge;
        }
        // DAR IMP 6.B2: B1 + costes adicionales - Oros menos, hasta 0.
        foreach ($costsLess as $discount) {
            $reduced = min(-(int) $discount['amount'], max(0, $effective - $floorPolicy->costsLessMinimum));
            if ($reduced > 0) {
                $effective -= $reduced;
                $applied[] = ['id' => $discount['id'], 'amount' => -$reduced, 'source' => $discount['source']];
            }
        }

        if ($base !== $printed) {
            array_unshift($applied, ['id' => 'fx.merlin_ambrosius.first_vigil_talisman_cost',
                'amount' => $base - $printed, 'source' => ['card' => 'Merlín Ambrosius']]);
        }

        return [
            'printed_cost' => $printed,
            'effective_cost' => $effective,
            'additional_gold' => $additionalGold,
            'modifiers' => $applied,
        ];
    }

    /**
     * Corona de Wessex: Oro adicional total por jugar una carta con el nombre
     * nombrado. Lo usa también la ruta de cartas de respuesta
     * (`ImperioResponseEligibility`), que no pasa por `cost()`.
     *
     * @param  array<string, mixed>  $card
     * @param  array<string, mixed>  $state
     */
    public function namedCardSurcharge(array $card, array $state): int
    {
        return array_sum(array_map(
            static fn (array $effect): int => max(0, (int) ($effect['additional_gold'] ?? 0)),
            $this->namedCardSurcharges($card, $state),
        ));
    }

    /**
     * Oro adicional total por jugar la carta (Corona de Wessex, Machu Pichu y Ruinas del Juicio): no
     * modifica su coste y se paga también al jugarla sin pagar su coste.
     *
     * @param  array<string, mixed>  $card
     * @param  array<string, mixed>  $state
     * @param  array<string, mixed>  $context
     */
    public function playSurcharge(array $card, array $state, array $context): int
    {
        // ADR-2249: sin los recargos temporales que impuso el rival de un jugador protegido.
        $blocked = array_map('strval', (array) ($context['player_shield_blocked_source_ids'] ?? []));
        if ($blocked !== []) {
            $state['temporary_effects'] = array_values(array_filter((array) ($state['temporary_effects'] ?? []),
                static fn (mixed $effect): bool => ! is_array($effect)
                    || ! in_array($effect['kind'] ?? null, ['named_card_surcharge', 'type_play_surcharge'], true)
                    || ! in_array((string) ($effect['source_instance_id'] ?? ''), $blocked, true)));
        }

        return $this->namedCardSurcharge($card, $state) + $this->typeSurcharge($card, $state, $context)
            + $this->lowCostSurcharge($card, $context);
    }

    /**
     * Ruinas del Juicio (`COSTE_NO_REDUCIBLE`): la carta no puede reducir su coste.
     * No afecta al coste alternativo ni a jugarla sin pagar su coste (Eder 2026-10-30).
     *
     * @param  array<string, mixed>  $card
     * @param  array<string, mixed>  $context
     */
    public function costReductionLocked(array $card, array $context): bool
    {
        $exempt = $context['cost_reduction_lock_exempt_types'] ?? null;

        return is_array($exempt) && ! $this->typeIn($card, $exempt);
    }

    /**
     * Ruinas del Juicio: Oro adicional por jugar una carta no exenta de coste
     * impreso hasta `maximum_printed_cost` (DAR FX 6.1.2), uno por copia.
     *
     * @param  array<string, mixed>  $card
     * @param  array<string, mixed>  $context
     */
    private function lowCostSurcharge(array $card, array $context): int
    {
        $printed = $this->numericCost($card['cost'] ?? null);
        if ($printed === null) {
            return 0;
        }
        $total = 0;
        foreach ((array) ($context['low_cost_play_additional_gold'] ?? []) as $rule) {
            // El Poeta: recargo por Nombre (`name`), sin tope de coste.
            if (isset($rule['name'])) {
                if (TextNormalizer::normalize((string) ($card['name'] ?? '')) === (string) $rule['name']) {
                    $total += max(0, (int) ($rule['gold'] ?? 0));
                }

                continue;
            }
            if ($printed <= (int) ($rule['maximum_printed_cost'] ?? -1)
                && ! $this->typeIn($card, (array) ($rule['exempt_card_types'] ?? []))) {
                $total += max(0, (int) ($rule['gold'] ?? 0));
            }
        }

        return $total;
    }

    /**
     * @param  array<string, mixed>  $card
     * @param  array<int, string>  $types
     */
    private function typeIn(array $card, array $types): bool
    {
        $type = $this->normalize((string) ($card['card_type'] ?? ''));

        return collect($types)->contains(fn (mixed $value): bool => str_contains($type, $this->normalize((string) $value)));
    }

    /**
     * Machu Pichu (continua, en `$context`) y Heracles Invencible (por el turno,
     * `type_play_surcharge` en `temporary_effects`): Oro adicional por tipo.
     *
     * @param  array<string, mixed>  $card
     * @param  array<string, mixed>  $state
     * @param  array<string, mixed>  $context
     */
    private function typeSurcharge(array $card, array $state, array $context): int
    {
        $type = $this->normalize((string) ($card['card_type'] ?? ''));
        $temporary = 0;
        foreach ((array) ($state['temporary_effects'] ?? []) as $effect) {
            if (is_array($effect) && ($effect['kind'] ?? null) === 'type_play_surcharge'
                && in_array($type, array_map(fn (mixed $value): string => $this->normalize((string) $value), (array) ($effect['card_types'] ?? [])), true)) {
                $temporary += max(0, (int) ($effect['additional_gold'] ?? 0));
            }
        }

        return $temporary + max(0, (int) (((array) ($context['play_additional_gold_by_type'] ?? []))[$type] ?? 0));
    }

    /**
     * @param  array<string, mixed>  $card
     * @param  array<string, mixed>  $state
     * @return array<int, array<string, mixed>>
     */
    private function namedCardSurcharges(array $card, array $state): array
    {
        $cardName = isset($card['name']) ? TextNormalizer::normalize((string) $card['name']) : '';
        if ($cardName === '') {
            return [];
        }

        return array_values(array_filter(
            (array) ($state['temporary_effects'] ?? []),
            static fn (mixed $effect): bool => is_array($effect)
                && ($effect['kind'] ?? null) === 'named_card_surcharge'
                && (string) ($effect['name'] ?? '') === $cardName
                // ADR-2262: un recargo sólo para «el próximo turno» (Tesoro de los Césares).
                && (int) ($effect['starts_turn'] ?? 0) <= (int) ($state['turn_number'] ?? 0)
                && (! isset($effect['expires_turn']) || (int) $effect['expires_turn'] >= (int) ($state['turn_number'] ?? 0)),
        ));
    }

    /**
     * Generated Gold must be consumed before physical Gold whenever it can pay
     * the announced card or ability. Among generated Gold, the one generated
     * "for something" (restricted by card type or minimum cost) goes first:
     * if the card being paid is one that can use it, it must not be left
     * behind while unrestricted generated Gold is spent instead (Eder,
     * 2026-10-04). Lakshmi restricts it also by race (`scope_race`): without
     * `$race` (abilities, taxes) that Gold never pays.
     *
     * `$purpose` is what is being paid: `play` (playing a card) or `ability`
     * (using an ability of the card). Restricted Gold also declares what it is
     * for (`scope_purposes`, default `['play']`): "genera un Oro para jugar
     * Aliados" (Behemoth) does not pay an Ally's ability, while "para jugar o
     * utilizar habilidades de Aliados" (Quincery Morris) declares both
     * (ADR-2191). Unrestricted generated Gold pays either.
     *
     * @param  array<string, mixed>  $state
     * @param  'play'|'ability'  $purpose
     * @return array{available:int,physical_required:int,resource_ids:array<int,string>}
     */
    public function payment(array $state, string|int $controllerPlayerId, string $cardType, int $cost, ?string $race = null, ?string $name = null, string $purpose = 'play', ?string $sourceZone = null): array
    {
        $type = $this->normalize($cardType);
        $normalizedRace = $this->normalize((string) $race);
        $restricted = [];
        $unrestricted = [];

        foreach ((array) ($state['generated_gold'] ?? []) as $resource) {
            if ((string) ($resource['controller_player_id'] ?? '') !== (string) $controllerPlayerId) {
                continue;
            }
            if ((int) ($resource['remaining'] ?? 0) < 1) {
                continue;
            }
            if (($resource['expires'] ?? null) === 'turn_end'
                && (int) ($resource['created_turn'] ?? 0) !== (int) ($state['turn_number'] ?? 0)) {
                continue;
            }

            $scope = $this->normalize((string) ($resource['scope_card_type'] ?? ''));
            if ($scope !== '' && ! str_contains($type, $scope)) {
                continue;
            }
            // Stonehenge: basta uno de los tipos ("Armas o Tótem").
            $scopes = array_map(fn ($value): string => $this->normalize((string) $value), (array) ($resource['scope_card_types'] ?? []));
            if ($scopes !== [] && ! collect($scopes)->contains(fn (string $value): bool => str_contains($type, $value))) {
                continue;
            }

            $minimumCardCost = isset($resource['minimum_card_cost'])
                ? (int) $resource['minimum_card_cost']
                : null;
            if ($minimumCardCost !== null && $cost < $minimumCardCost) {
                continue;
            }
            // Solomon el Cazador IMP ("para jugar Armas de coste 1 de tu mano"): tope de coste y zona de origen. Sin
            // `$sourceZone` (vistas previas de la elegibilidad) no se descarta por zona; la jugada real la pasa.
            $maximumCardCost = isset($resource['maximum_card_cost']) ? (int) $resource['maximum_card_cost'] : null;
            if ($maximumCardCost !== null && $cost > $maximumCardCost) {
                continue;
            }
            $sourceZones = array_values(array_map('strval', (array) ($resource['scope_source_zones'] ?? [])));
            if ($sourceZones !== [] && $sourceZone !== null && ! in_array($sourceZone, $sourceZones, true)) {
                continue;
            }

            $scopeRace = $this->normalize((string) ($resource['scope_race'] ?? ''));
            if ($scopeRace !== '' && $scopeRace !== $normalizedRace) {
                continue;
            }

            // Thor Hijo de Odín ("Armas o Aliados Guerrero"): basta una opción, y cada
            // opción puede exigir tipo y Raza a la vez.
            $options = (array) ($resource['scope_options'] ?? []);
            if ($options !== [] && ! collect($options)->contains(function (mixed $option) use ($type, $normalizedRace): bool {
                $optionType = $this->normalize((string) data_get($option, 'card_type', ''));
                $optionRace = $this->normalize((string) data_get($option, 'race', ''));

                return ($optionType === '' || str_contains($type, $optionType))
                    && ($optionRace === '' || $optionRace === $normalizedRace);
            })) {
                continue;
            }

            // Puerta del Sol ("para jugar Aliados *Inti* o *Viracocha*"): el Nombre de la
            // carta pagada debe concordar con alguna palabra (DAR FX 4.9); sin `$name`
            // (habilidades, recargos) ese Oro nunca paga.
            $scopeNames = array_values(array_filter(array_map('strval', (array) ($resource['scope_name_concordances'] ?? []))));
            if ($scopeNames !== [] && ! collect($scopeNames)->contains(
                fn (string $word): bool => CatalogCastleSearchChoice::nameConcords((string) $name, $word),
            )) {
                continue;
            }

            if ($scope !== '' || $scopes !== [] || $minimumCardCost !== null || $maximumCardCost !== null || $sourceZones !== [] || $scopeRace !== '' || $options !== [] || $scopeNames !== []) {
                if (! in_array($purpose, (array) ($resource['scope_purposes'] ?? ['play']), true)) {
                    continue;
                }
                $restricted[] = (string) ($resource['id'] ?? '');
            } else {
                $unrestricted[] = (string) ($resource['id'] ?? '');
            }
        }

        $matching = [...$restricted, ...$unrestricted];
        $available = min($cost, count($matching));

        return [
            'available' => $available,
            'physical_required' => max(0, $cost - $available),
            'resource_ids' => array_slice(array_values(array_filter($matching)), 0, $available),
        ];
    }

    /**
     * Totales de pago para los recargos posibles de los objetivos públicos.
     * Recalcula también el Oro generado: no se suma el recargo al Oro físico ya calculado.
     *
     * @param  array<string, mixed>  $state
     * @param  array<string, int>  $taxByInstanceId
     * @return array<int, array{physical_gold_required:int,generated_gold_used:int,payment_gold_required:int}>
     */
    public function paymentsWithAffectTax(array $state, string $playerId, string $cardType, int $baseCost, array $taxByInstanceId, ?string $race = null, ?string $name = null, string $purpose = 'play'): array
    {
        $payments = [];
        for ($tax = 0; $tax <= array_sum($taxByInstanceId); $tax++) {
            $payment = $this->payment($state, $playerId, $cardType, $baseCost + $tax, $race, $name, $purpose);
            $payments[$tax] = [
                'physical_gold_required' => $payment['physical_required'],
                'generated_gold_used' => $payment['available'],
                'payment_gold_required' => $baseCost + $tax,
            ];
        }

        return $payments;
    }

    /** @param array<string, mixed> $state */
    public function abilityUsed(array $state, string $sourceInstanceId, string $abilityId, string $scope = 'source_instance', string $controllerPlayerId = ''): bool
    {
        $usage = (array) ($state['ability_usage'] ?? []);

        // La clave por nombre también la deja Red de Plata ("esa habilidad no puede volver a
        // utilizarse por el turno"): bloquea todas las copias, no sólo la Cancelada (Eder 2026-10-05).
        return (bool) ($usage[$this->usageKey($state, $sourceInstanceId, $abilityId, $scope, $controllerPlayerId)] ?? false)
            || $this->abilityCancelLocked($state, $abilityId);
    }

    /**
     * Red de Plata dejó bloqueada esta habilidad por el turno en todas sus copias, aunque le
     * queden usos (Beelzebub, "hasta tres veces por turno"). Sólo esa habilidad: las demás de
     * la misma carta siguen disponibles (Eder 2026-10-10).
     *
     * @param  array<string, mixed>  $state
     */
    public function abilityCancelLocked(array $state, string $abilityId): bool
    {
        $usage = (array) ($state['ability_usage'] ?? []);

        return (bool) ($usage[$this->usageKey($state, '', $abilityId, 'ability_name')] ?? false);
    }

    /** @param array<string, mixed> $state */
    public function markAbilityUsed(array $state, string $sourceInstanceId, string $abilityId, string $scope = 'source_instance', string $controllerPlayerId = ''): array
    {
        $state['ability_usage'][$this->usageKey($state, $sourceInstanceId, $abilityId, $scope, $controllerPlayerId)] = true;

        return $state;
    }

    /**
     * Cuántas veces se activó esta habilidad en el turno actual (Beelzebub,
     * "Hasta tres veces por turno"). Comparte clave con `abilityUsed()`: un
     * `true` heredado de `markAbilityUsed()` cuenta como 1 uso.
     *
     * @param  array<string, mixed>  $state
     */
    public function abilityUseCount(array $state, string $sourceInstanceId, string $abilityId, string $scope = 'source_instance'): int
    {
        $stored = ($state['ability_usage'] ?? [])[$this->usageKey($state, $sourceInstanceId, $abilityId, $scope)] ?? 0;

        return $stored === true ? 1 : max(0, (int) $stored);
    }

    /** @param array<string, mixed> $state */
    public function incrementAbilityUse(array $state, string $sourceInstanceId, string $abilityId, string $scope = 'source_instance'): array
    {
        $state['ability_usage'][$this->usageKey($state, $sourceInstanceId, $abilityId, $scope)]
            = $this->abilityUseCount($state, $sourceInstanceId, $abilityId, $scope) + 1;

        return $state;
    }

    /** @param array<string, mixed> $state */
    public function isAbilitySuppressed(array $state, string $instanceId): bool
    {
        foreach ((array) ($state['temporary_effects'] ?? []) as $effect) {
            if (($effect['kind'] ?? null) !== 'suppress_abilities') {
                continue;
            }
            if ((string) ($effect['target_instance_id'] ?? '') !== $instanceId) {
                continue;
            }
            if (($effect['expires'] ?? null) === 'turn_end'
                && (int) ($effect['created_turn'] ?? 0) !== (int) ($state['turn_number'] ?? 0)) {
                continue;
            }
            if (($effect['expires'] ?? null) === 'until_controller_next_turn'
                && (int) ($effect['expires_turn'] ?? PHP_INT_MAX) <= (int) ($state['turn_number'] ?? 0)) {
                continue;
            }

            return true;
        }

        return false;
    }

    /**
     * Finish state whose duration is “this turn” during step c of the Final
     * Phase. Entering Final is not enough: beginning-of-Final windows must still
     * see those effects.
     *
     * @param  array<string, mixed>  $state
     */
    public function expireTurnEffects(array $state): array
    {
        if (($state['phase_code'] ?? null) !== 'final') {
            return $state;
        }

        $turn = (int) ($state['turn_number'] ?? 0);
        $event = new CanonicalGameEvent(
            clientActionId: 'runtime-final-cleanup',
            actorId: (string) ($state['active_player_id'] ?? 'system'),
            type: CanonicalEventType::TurnEnded,
            stateVersion: max(1, (int) ($state['state_version'] ?? 1)),
            publicPayload: [
                'turn_number' => $turn,
                'player_id' => (string) ($state['active_player_id'] ?? ''),
                'phase_code' => 'final',
                'step_code' => (string) ($state['step_code'] ?? ''),
            ],
        );
        $state['generated_gold'] = array_values(array_filter(
            (array) ($state['generated_gold'] ?? []),
            fn (array $resource): bool => ! $this->expiration->expiresOn($resource, $event),
        ));
        $state['temporary_effects'] = array_values(array_filter(
            (array) ($state['temporary_effects'] ?? []),
            fn (array $effect): bool => ! $this->expiration->expiresOn($effect, $event),
        ));
        $state['turn_restrictions'] = array_values(array_filter(
            (array) ($state['turn_restrictions'] ?? []),
            fn (array $restriction): bool => ! $this->expiration->expiresOn($restriction, $event),
        ));
        // "Este turno" (Descanso de los Dioses): una prevención de daño con
        // `expires_when` de fin de turno no la atrapaba nadie -sólo se podaba
        // al comienzo de turno, y esa poda filtra por `turn_started`-.
        $state['damage_preventions'] = array_values(array_filter(
            (array) ($state['damage_preventions'] ?? []),
            fn (array $prevention): bool => ! $this->expiration->expiresOn($prevention, $event),
        ));

        // Sólo se podan usos de turnos anteriores: la clave ya lleva el número
        // de turno, y borrar los del turno actual reabría "una vez por turno"
        // (Wakizashi) en el descarte por exceso, que sigue en la misma Fase
        // Final después de `end_turn`.
        foreach (array_keys((array) ($state['ability_usage'] ?? [])) as $key) {
            if ((int) strtok((string) $key, ':') < $turn) {
                unset($state['ability_usage'][$key]);
            }
        }

        return $state;
    }

    /** @param array<string, mixed> $state */
    public function expireBeginningOfTurnEffects(array $state): array
    {
        $event = new CanonicalGameEvent(
            clientActionId: 'runtime-turn-start-cleanup',
            actorId: (string) ($state['active_player_id'] ?? 'system'),
            type: CanonicalEventType::TurnStarted,
            stateVersion: max(1, (int) ($state['state_version'] ?? 1)),
            publicPayload: [
                'turn_number' => (int) ($state['turn_number'] ?? 1),
                'player_id' => (string) ($state['active_player_id'] ?? ''),
                'phase_code' => 'agrupacion',
                'step_code' => 'main',
            ],
        );
        $state['temporary_effects'] = array_values(array_filter(
            (array) ($state['temporary_effects'] ?? []),
            fn (array $effect): bool => ! $this->expiration->expiresOn($effect, $event),
        ));
        $state['damage_preventions'] = array_values(array_filter(
            (array) ($state['damage_preventions'] ?? []),
            fn (array $prevention): bool => ! $this->expiration->expiresOn($prevention, $event),
        ));
        // "Hasta tu próximo turno" (Thanatos el Oscuro): vence al comenzar ese turno.
        $state['turn_restrictions'] = array_values(array_filter(
            (array) ($state['turn_restrictions'] ?? []),
            fn (array $restriction): bool => ! $this->expiration->expiresOn($restriction, $event),
        ));

        return $state;
    }

    /** @param array<string, mixed> $context */
    private function conditionMatches(array $condition, array $context): bool
    {
        return match ($condition['type'] ?? null) {
            'always' => true,
            // Niall ("Puedes jugarlo en Guerra de Talismanes, reduciendo su coste..."): el
            // descuento sólo vale si se juega en la Guerra de Talismanes.
            'played_in_talisman_war' => ImperioTurnStructure::current((array) ($context['state'] ?? []))['code'] === TurnWindow::TALISMAN_WAR_PRIORITY->value,
            // Imperio (ADR-2188): "Puedes jugarlo al comienzo del Bloqueo reduciendo su coste en un
            // Oro" (Hipólito Villegas, Luis Carrera): el descuento sólo vale en ese momento.
            'played_in_play_moment' => Imperio\PlayMoments::currentStep((array) ($context['state'] ?? [])) === ($condition['step'] ?? null),
            // El Lobo IMP (ADR-2201): un dato del contexto llega al mínimo ("si controlas tres o más ...").
            'context_at_least' => (int) ($context[(string) ($condition['key'] ?? '')] ?? 0) >= (int) ($condition['minimum'] ?? PHP_INT_MAX),
            // Jabberwocky y Septimus IMP ("Si no controlas Aliados de coste 1 o menos", ADR-2372): par de `context_at_least`.
            'context_at_most' => (int) ($context[(string) ($condition['key'] ?? '')] ?? 0) <= (int) ($condition['maximum'] ?? -1),
            'controller_controls_race' => $this->controlsRace(
                (array) ($context['controlled_races'] ?? []),
                (string) ($condition['race'] ?? ''),
                (int) ($condition['minimum_cards'] ?? 1),
            ),
            // Anillo de Agua ("Si controlas Aliados Caballero o Héroe"): basta un Aliado de
            // cualquiera de las razas listadas.
            'controller_controls_any_race' => collect((array) ($condition['races'] ?? []))
                ->contains(fn ($race): bool => $this->controlsRace((array) ($context['controlled_races'] ?? []), (string) $race, 1)),
            // Lanza de Lugh ("si controlas un Aliado *Lugh*"): Nombre por concordancia
            // (DAR FX 4.9) de los Aliados en Línea de Defensa/Ataque de quien la juega.
            'controller_controls_ally_name_concordance' => collect((array) ($context['controlled_ally_names'] ?? []))
                ->contains(fn (mixed $name): bool => CatalogCastleSearchChoice::nameConcords((string) $name, (string) ($condition['name'] ?? ''))),
            // Cailte Mac Ronain ("Si hay Aliados Caballero en tu Línea de Ataque"): al menos
            // un Aliado de esa Raza en la Línea de Ataque de quien la juega (conteo de Amergin).
            'controller_attack_line_race' => $this->raceCount(
                (array) ($context['controlled_attack_ally_races'] ?? []),
                (string) ($condition['race'] ?? ''),
            ) >= max(1, (int) ($condition['minimum_cards'] ?? 1)),
            // Kerana ("Si controlas dos o más Aliados *Balam*"): Aliados propios en juego cuyo
            // Nombre concuerda (DAR FX 4.9), al menos `minimum_cards`.
            'controller_controls_ally_name_concordance_count' => collect((array) ($context['controlled_ally_names'] ?? []))
                ->filter(fn (mixed $name): bool => CatalogCastleSearchChoice::nameConcords((string) $name, (string) ($condition['name'] ?? '')))
                ->count() >= max(1, (int) ($condition['minimum_cards'] ?? 1)),
            // Aife ("Si tu oponente botó cuatro o más cartas este turno").
            'opponent_milled_this_turn_at_least' => (int) ($context['opponent_milled_this_turn'] ?? 0) >= max(1, (int) ($condition['minimum_cards'] ?? 1)),
            // Venganza de Medea.
            'own_ally_destroyed_by_opponent_this_turn' => (bool) ($context['own_ally_destroyed_by_opponent_this_turn'] ?? false),
            // Escudo Anglosajón ("Si controlas un Arma"): Armas en juego bajo tu control.
            'controller_controls_weapon' => (int) ($context['controlled_weapon_in_play_count'] ?? 0) > 0,
            // Kukulcan ("Si hay tres o más Aliados Dragón en tu Destierro"): Aliados de
            // esa raza cuyo dueño es quien juega la carta, en su Destierro.
            'controller_banished_race_allies' => $this->raceCount(
                (array) ($context['own_banished_ally_races'] ?? []),
                (string) ($condition['race'] ?? ''),
            ) >= max(1, (int) ($condition['minimum_cards'] ?? 1)),
            'controller_controls_no_ally_maximum_cost' => ! $this->hasCostAtMost(
                (array) ($context['controlled_ally_costs'] ?? []),
                (int) ($condition['maximum_cost'] ?? 0),
            ),
            // Venatio Romana ("Si tu oponente controla más Aliados que tú"): Aliados en las Líneas.
            'opponent_controls_more_allies' => (bool) ($context['opponent_controls_more_allies'] ?? false),
            'controller_has_fewer_gold_than_opponent' => (int) ($context['controlled_gold_count'] ?? 0)
                < (int) ($context['opponent_gold_count'] ?? 0),
            'apofis_alternate_cost_selected' => (bool) ($context['apofis_alternate_cost_selected'] ?? false)
                && (int) ($context['controller_castle_count'] ?? 0) >= 3,
            default => false,
        };
    }

    /** @param array<int|string, mixed> $controlledRaces */
    private function controlsRace(array $controlledRaces, string $race, int $minimum): bool
    {
        return $this->raceCount($controlledRaces, $race) >= max(1, $minimum);
    }

    /** @param array<int, mixed> $controlledRaces */
    private function raceCount(array $controlledRaces, string $race): int
    {
        $needle = $this->normalize($race);

        return count(array_filter(
            $controlledRaces,
            fn ($value): bool => $this->normalize((string) $value) === $needle,
        ));
    }

    /** @param array<int, mixed> $costs */
    private function hasCostAtMost(array $costs, int $maximum): bool
    {
        foreach ($costs as $cost) {
            $numeric = $this->numericCost($cost);
            if ($numeric !== null && $numeric <= $maximum) {
                return true;
            }
        }

        return false;
    }

    /**
     * Debe coincidir con `MatchEffectConditionGuard::onceTurnUsageKey()`: la
     * misma condición `once_per_turn` puede declarar `scope: 'ability_name'`
     * (restricción por nombre de habilidad, compartida entre copias, p. ej.
     * Tyet/Cuervo Nocturno) en vez del alcance por instancia física de
     * siempre. Antes de este parámetro, esta clave ignoraba ese alcance por
     * completo y calculaba siempre por instancia, así que el halo de
     * "activable" (calculado aquí) y el uso real registrado por el motor
     * (calculado con el alcance correcto) leían/escribían claves distintas
     * del mismo mapa `ability_usage`.
     *
     * `controller_ability_name` ("Sólo puedes utilizar la habilidad de un Stoor Worm por
     * turno"): el límite es del jugador ("puedes"), compartido entre SUS copias; las del
     * rival llevan su propio uso en el mismo turno (Eder 27-11-2026). Sin jugador cae en la
     * clave por nombre, que es la más restrictiva.
     *
     * @param  array<string, mixed>  $state
     */
    private function usageKey(array $state, string $sourceInstanceId, string $abilityId, string $scope = 'source_instance', string $controllerPlayerId = ''): string
    {
        $turnNumber = (int) ($state['turn_number'] ?? 0);
        if ($scope === 'controller_ability_name' && $controllerPlayerId === '') {
            $scope = 'ability_name';
        }

        // Mismo formato que `MatchEffectConditionGuard::onceTurnUsageKey()` (Dante).
        return match ($scope) {
            'ability_name' => $turnNumber.':'.$abilityId,
            'controller_ability_name' => $turnNumber.':controller:'.$controllerPlayerId.':'.$abilityId,
            default => $turnNumber.':'.$sourceInstanceId.':'.$abilityId,
        };
    }

    private function numericCost(mixed $value): ?int
    {
        if (is_int($value)) {
            return max(0, $value);
        }
        if (is_string($value) && preg_match('/^\d+$/', trim($value)) === 1) {
            return max(0, (int) trim($value));
        }

        return null;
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
