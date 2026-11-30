<?php

namespace App\Domain\Game\Effects;

use App\Domain\Game\Enums\GameFormat;

final class EffectDefinitionValidator
{
    public const OPCODES = [
        'draw_cards',
        'draw_by_bearer_strength',
        'mill_cards',
        'mill_each_by_opponent_gold',
        'mill_by_banished_allies',
        'move_card',
        'move_cards',
        'shuffle_zone',
        'shuffle_cards_into_castle',
        'shuffle_matching_into_castles',
        'set_orientation',
        'set_counter',
        'generate_gold',
        'generate_gold_if_distinct_types',
        'suppress_abilities',
        'grant_keyword',
        'modify_strength',
        'double_combat_damage',
        'add_play_surcharge',
        'banish_combat_damage',
        'public_announcement',
        'revert_control_to_owners',
        'gain_control',
        'put_cemetery_ally_in_play_under_control',
        'convert_to_blank_gold',
        'convert_top_opponent_castle_to_blank_gold',
        'convert_to_blank_permanent',
        'convert_to_gold_with_ability',
        'convert_to_original_ally',
        'register_turn_restriction',
        'register_ally_name_play_lock',
        'prevent_combat_damage',
        'restrict_combat',
        'destroy_card',
        'suppress_and_destroy_opponent_non_gold',
        'reveal_until',
        'regroup_paid_gold',
        'pay_reserve_gold',
        'regroup_source',
        'regroup_cards',
        'play_cemetery_card_free',
        'play_hand_card_free',
        'change_weapon_bearer',
        'swap_strength',
        'destroy_allies_with_strength_at_most',
        'name_card_play_lock',
        'name_card_for_source',
        'name_card_effects',
        'grant_player_shield',
        // Fisión Nuclear (ADR-2479): para afectar tus cartas en juego, el rival Destierra una carta de su mano.
        'grant_affect_hand_banish_tax',
        'grant_trigger_watch',
        // Ayyappan IMP: un uso extra de la habilidad de un Arma que activaste este turno.
        'grant_weapon_ability_reuse',
        'put_on_castle_bottom',
        'put_castle_end_in_hand',
        'opponent_banish_hand_card',
        'each_player_cemetery_ally_to_play',
        'look_top_keep_order_rest',
        'put_destroyed_owned_allies_in_play',
        'opponent_chooses_mill_or_return_ally',
        'play_opponent_cemetery_talisman',
        'play_cemetery_card',
        'grant_cemetery_play',
        // Reina Ana IMP: jugar la propia fuente desde su Castillo, pagando su coste reducido.
        'grant_self_castle_play',
        'copy_gold',
        'gain_abilities',
        'record_gold_put',
        'cancel_attacks',
        'discard_card',
        'discard_random',
        // Demonio de las Cadenas ("tu oponente muestra una carta al azar de su mano").
        'reveal_random_hand_card',
        // Cockatriz ("el Aliado que lo bloquea es Destruido en la Fase Final").
        'final_phase_destroy_watch',
        // Quetzalcoatl ("cada jugador Descarta su mano"): toda la mano, sin elección.
        'discard_hand',
        'register_manual_step',
        'play_card_without_cost',
        'play_ally_from_castle_reduced',
        'reorder_castle_top',
        // Ailill Mac Mata: muestra tu mano y el oponente Bota por cada carta que cumpla el filtro.
        'reveal_own_hand_opponent_mills_per_match',
        'play_ally_reduced_by_choice_count',
        'suppress_gold_to_paid',
        'put_tyet_hand_on_castle_bottom',
        'put_source_and_other_hand_on_castle_bottom',
        'banish_top_cards',
        'banish_selected_then_draw',
        'shuffle_selected_cemeteries_then_draw_paid_cost',
        'convert_to_same_type_blank',
        'reveal_until_groups',
        'distribute_castle_top_two',
        'open_castle_search',
        // Abu Simbel IMP (ADR-2507).
        'each_player_gains_control_of_owned',
        // Hermes: "puedes mirar y ordenar las primeras tres cartas de tu Castillo".
        'order_own_castle_top', 'prevent_damage_from_blocked_attacker', 'deals_no_damage',
        'look_at_hand',
        'banish_damage_cards',
        'name_card_suppress_while_carried',
        // Yggdrasil: lo resuelve `MatchStackResolver::resolveCompiledTrigger()`.
        'shuffle_all_allies_in_play',
        'shuffle_opponent_allies_cost_2_or_less_in_play',
        'shuffle_allies_cost_3_or_less_in_play',
        'destroy_allies_not_dragon_or_epic_hero_in_play',
        'destroy_allies_strength_2_or_less_in_play',
        'destroy_other_non_gold_cards_in_play',
        'banish_all_totems_and_weapons_in_play',
        'convert_totem_to_ally_for_turn',
        // Guthrum: lo cierra `MatchEachPlayerSacrificeService`.
        'each_player_draw_discard',
        'each_player_optional_draw',
        'player_may_shuffle_own_cemetery_card',
        // Devastador: lo cierra `MatchEachPlayerSacrificeService`.
        'each_player_hand_to',
        // Húsar Cazador y Reina Ana IMP: lo cierra `MatchEachPlayerSacrificeService`.
        'each_player_discard_hand_card',
        'each_player_shuffle_hand_card',
        // Estaca IMP (ADR-2448): Barajar de tu mano tantas como el coste de la carta elegida.
        'shuffle_own_hand_by_target_cost',
        'each_player_destroy_or_discard',
        'each_player_destroys_own_ally',
        // Daimyo Corrupto: lo cierra `MatchEachPlayerSacrificeService`.
        'opponent_pays_gold_or_mill',
    ];

    public const ZONES = [
        'castle',
        'hand',
        'gold_reserve',
        'paid_gold',
        'defense_line',
        'attack_line',
        'support_line',
        'cemetery',
        'banishment',
    ];

    public const TRIGGERS = [
        'activated',
        'enters_play',
        'turn_started',
        'phase_started',
        'declared_attacker',
        'declared_blocker',
        'attacker_not_blocked',
        'dealt_damage',
        'destroyed',
        'card_annulled',
        'ability_cancelled',
        'card_resolved',
        'card_paid',
        'gold_put',
        'gold_regrouped',
        'ally_line_moved',
        'weapon_attached',
        'castle_top_banished',
        'cards_milled_by_effect',
        'cards_shuffled',
        'banished',
        'put_in_cemetery',
        'leaves_play',
        'searches_castle',
        'draws_card',
        'card_discarded',
        'opponent_card_played',
        'card_played',
    ];

    private const ROOT_KEYS = [
        'effect_key',
        'identity',
        'version',
        'status',
        'automation_level',
        'source',
        'compatibility',
        'trigger',
        'conditions',
        'choices',
        'operations',
        'fallback',
    ];

    public function validate(array $definition): array
    {
        $errors = [];
        if (strlen(json_encode($definition, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '') > config('eryzer.effects.limits.context_bytes', 8192) * 4) {
            $errors[] = 'definition_size_limit';
        }
        foreach (array_diff(array_keys($definition), self::ROOT_KEYS) as $key) {
            $errors[] = 'unknown_root_field:'.$key;
        }
        foreach (self::ROOT_KEYS as $key) {
            if (! array_key_exists($key, $definition)) {
                $errors[] = 'missing:'.$key;
            }
        }
        if (! is_string($definition['effect_key'] ?? null)
            || ! preg_match('/^[a-z0-9_.-]{3,120}$/', $definition['effect_key'] ?? '')) {
            $errors[] = 'invalid_effect_key';
        }
        if (! is_int($definition['version'] ?? null) || ($definition['version'] ?? 0) < 1) {
            $errors[] = 'invalid_version';
        }
        if (! in_array($definition['status'] ?? null, [
            'documented',
            'manual_only',
            'partially_automated',
            'fully_automated',
            'disabled',
            'blocked_by_ambiguity',
            'deprecated',
        ], true)) {
            $errors[] = 'invalid_status';
        }
        if (! in_array($definition['automation_level'] ?? null, ['manual_only', 'partial', 'full'], true)) {
            $errors[] = 'invalid_automation_level';
        }
        if (! is_array($definition['identity'] ?? null)
            || empty($definition['identity']['name'])
            || empty($definition['identity']['edition'])) {
            $errors[] = 'incomplete_identity';
        }
        if (! is_array($definition['source'] ?? null)
            || empty($definition['source']['document'])
            || empty($definition['source']['hash'])) {
            $errors[] = 'missing_source';
        }
        if (! is_string($definition['source']['hash'] ?? null)
            || preg_match('/^[a-f0-9]{64}$/', (string) ($definition['source']['hash'] ?? '')) !== 1) {
            $errors[] = 'invalid_source_hash';
        }
        if (($definition['source']['type'] ?? null) !== 'test_only'
            && empty($definition['identity']['external_id'])
            && empty($definition['identity']['master_slug'])) {
            $errors[] = 'production_identity_requires_external_id_or_master_slug';
        }
        // Formato explícito, prefijo de clave y slug del mismo formato (B7, ADR-2162).
        $format = GameFormat::tryFrom((string) ($definition['identity']['format'] ?? ''));
        if ($format === null) {
            $errors[] = 'invalid_identity_format';
        } else {
            if (! EffectPackFormat::keyMatches((string) ($definition['effect_key'] ?? ''), $format)) {
                $errors[] = 'effect_key_prefix_does_not_match_format';
            }
            $slug = $definition['identity']['master_slug'] ?? null;
            if (is_string($slug) && $slug !== '' && ! EffectPackFormat::slugMatches($slug, $format)) {
                $errors[] = 'master_slug_does_not_match_format';
            }
        }
        if (! in_array($definition['trigger']['type'] ?? null, self::TRIGGERS, true)) {
            $errors[] = 'unsupported_trigger';
        }
        $triggerType = $definition['trigger']['type'] ?? null;
        if ($triggerType !== null && $triggerType !== 'activated') {
            $sourceZones = $definition['trigger']['source_zones'] ?? null;
            if (! is_array($sourceZones) || $sourceZones === [] || array_diff($sourceZones, self::ZONES)) {
                $errors[] = 'compiled_trigger_requires_valid_source_zones';
            }
            if (! is_bool($definition['trigger']['optional'] ?? null)) {
                $errors[] = 'compiled_trigger_requires_optional_flag';
            }
            if (isset($definition['trigger']['ability_cannot_be_cancelled'])
                && ! is_bool($definition['trigger']['ability_cannot_be_cancelled'])) {
                $errors[] = 'invalid_trigger_cancellation_protection';
            }
            if (isset($definition['trigger']['cancel_additional_gold'])
                && (! is_int($definition['trigger']['cancel_additional_gold'])
                    || $definition['trigger']['cancel_additional_gold'] < 1)) {
                $errors[] = 'invalid_trigger_cancel_additional_gold';
            }
            if (isset($definition['trigger']['granted_by_temporary_effect'])
                && (! is_string($definition['trigger']['granted_by_temporary_effect'])
                    || $definition['trigger']['granted_by_temporary_effect'] === '')) {
                $errors[] = 'invalid_trigger_granted_by_temporary_effect';
            }
            if (isset($definition['trigger']['source_scope'])
                && ! in_array($definition['trigger']['source_scope'], ['self', 'controller_allies', 'other_controller_allies', 'opponent_allies', 'blocked_attacker', 'controller_blocked_attackers', 'attached_bearer', 'blocked_bearer', 'any_card'], true)) {
                $errors[] = 'invalid_trigger_source_scope';
            }
            if (in_array($definition['trigger']['source_scope'] ?? null, ['blocked_attacker', 'controller_blocked_attackers', 'blocked_bearer'], true)
                && $triggerType !== 'declared_blocker') {
                $errors[] = 'blocked_attacker_scope_requires_declared_blocker';
            }
            if (isset($definition['trigger']['once_per_turn'])
                && (! is_string($definition['trigger']['once_per_turn']['ability_id'] ?? null)
                    || ($definition['trigger']['once_per_turn']['ability_id'] ?? '') === ''
                    || ! in_array($definition['trigger']['once_per_turn']['scope'] ?? null, ['source_instance', 'controller_ability_name'], true)
                    || ! is_int($definition['trigger']['once_per_turn']['max_uses'] ?? 1)
                    || ($definition['trigger']['once_per_turn']['max_uses'] ?? 1) < 1)) {
                $errors[] = 'invalid_trigger_once_per_turn';
            }
            if (isset($definition['trigger']['cancel_lock_scope'])
                && $definition['trigger']['cancel_lock_scope'] !== 'ability_name') {
                $errors[] = 'invalid_trigger_cancel_lock_scope';
            }
            if (isset($definition['trigger']['once_per_turn_on_announce'])
                && (! is_string($definition['trigger']['once_per_turn_on_announce']['ability_id'] ?? null)
                    || ($definition['trigger']['once_per_turn_on_announce']['ability_id'] ?? '') === ''
                    || ! in_array($definition['trigger']['once_per_turn_on_announce']['scope'] ?? 'source_instance', ['source_instance', 'controller_ability_name'], true))) {
                $errors[] = 'invalid_trigger_once_per_turn_on_announce';
            }
            foreach ((array) ($definition['trigger']['event_requirements'] ?? []) as $allowed) {
                if (! is_array($allowed) || $allowed === [] || count($allowed) > 20) {
                    $errors[] = 'invalid_trigger_event_requirements';
                }
            }
        }
        if (! is_array($definition['conditions'] ?? null)
            || ! is_array($definition['choices'] ?? null)
            || ! is_array($definition['operations'] ?? null)) {
            $errors[] = 'invalid_nodes';
        }
        $requiredOpcodes = $definition['compatibility']['required_opcodes'] ?? null;
        if (! is_array($definition['compatibility'] ?? null)
            || ! is_string($definition['compatibility']['engine_min'] ?? null)
            || $definition['compatibility']['engine_min'] === ''
            || ! is_array($requiredOpcodes)
            || array_diff($requiredOpcodes, self::OPCODES)) {
            $errors[] = 'invalid_compatibility';
        } else {
            $declared = array_values(array_unique($requiredOpcodes));
            $used = array_values(array_unique(array_filter(array_map(
                static fn (mixed $operation): ?string => is_array($operation)
                    ? ($operation['opcode'] ?? null)
                    : null,
                $definition['operations'] ?? [],
            ))));
            sort($declared);
            sort($used);
            if ($declared !== $used) {
                $errors[] = 'required_opcodes_mismatch';
            }
        }
        if (count($definition['operations'] ?? []) > 20) {
            $errors[] = 'operation_limit';
        }
        if (count($definition['choices'] ?? []) > 8) {
            $errors[] = 'choice_limit';
        }

        $choiceKeys = [];
        foreach ($definition['choices'] ?? [] as $choice) {
            if (! is_array($choice) || empty($choice['key']) || isset($choiceKeys[$choice['key']])) {
                $errors[] = 'invalid_or_duplicate_choice';

                continue;
            }
            $choiceKeys[$choice['key']] = true;
            if (isset($choice['answered_by'])
                && ! in_array($choice['answered_by'], ['controller', 'opponent'], true)) {
                $errors[] = 'invalid_choice_answered_by';
            }
            if (! in_array($choice['type'] ?? null, [
                'single_card',
                'multi_card',
                'option',
                'number',
            ], true)) {
                $errors[] = 'unsupported_choice_type';
            }
            if (in_array($choice['type'] ?? null, ['single_card', 'multi_card'], true)) {
                $query = $choice['query'] ?? [];
                // `any_of` (Dragón Devastador): cada alternativa reemplaza las zonas
                // de la consulta base, así que se validan las de cada una.
                $alternatives = is_array($query['any_of'] ?? null)
                    ? array_map(fn ($alternative): array => array_replace($query, (array) $alternative), $query['any_of'])
                    : [$query];
                foreach ($alternatives === [] ? [[]] : $alternatives as $alternative) {
                    if (empty($alternative['zones']) || ! is_array($alternative['zones'])
                        || count($alternative['zones']) > count(self::ZONES)
                        || array_diff($alternative['zones'], self::ZONES)) {
                        $errors[] = 'invalid_target_query';
                    }
                }
                if (isset($query['orientation'])
                    && ! in_array($query['orientation'], ['ready', 'rotated'], true)) {
                    $errors[] = 'invalid_target_orientation';
                }
                $minimum = (int) ($choice['minimum'] ?? (($choice['optional'] ?? false) ? 0 : 1));
                $maximum = (int) ($choice['maximum'] ?? ($choice['type'] === 'single_card' ? 1 : 10));
                if ($minimum < 0 || $maximum < 1 || $minimum > $maximum || $maximum > 50) {
                    $errors[] = 'invalid_choice_cardinality';
                }
                // Carlomagno ("hasta un Aliado y/o hasta un Tótem"): tope de
                // cartas elegidas por tipo de carta dentro de un `multi_card`.
                if (isset($choice['maximum_per_card_type'])
                    && ($choice['type'] !== 'multi_card'
                        || ! is_int($choice['maximum_per_card_type'])
                        || $choice['maximum_per_card_type'] < 1)) {
                    $errors[] = 'invalid_choice_cardinality';
                }
                // Dragón Devastador ("hasta un Oro … y hasta dos cartas que no sean
                // Oro"): tope de Oros y de cartas que no son Oro dentro de un `multi_card`.
                foreach (['maximum_gold', 'maximum_non_gold'] as $groupMaximum) {
                    if (isset($choice[$groupMaximum])
                        && ($choice['type'] !== 'multi_card'
                            || ! is_int($choice[$groupMaximum])
                            || $choice[$groupMaximum] < 0)) {
                        $errors[] = 'invalid_choice_cardinality';
                    }
                }
            }
            if (($choice['type'] ?? null) === 'option'
                && (empty($choice['options']) || count($choice['options']) > 20)) {
                $errors[] = 'invalid_choice_options';
            }
            // ADR-2245: una opción compuesta («draw+mill») no repite modo.
            foreach ((array) (($choice['type'] ?? null) === 'option' ? ($choice['options'] ?? []) : []) as $option) {
                $value = is_array($option) ? ($option['value'] ?? '') : $option;
                if (is_string($value) && ChoiceModes::repeatsMode($value)) {
                    $errors[] = 'invalid_choice_options';
                }
            }
            // Apsu Primordial ("elige un número"): se escribe del 1 al 99 (Eder 2026-10-28).
            if (($choice['type'] ?? null) === 'number') {
                $minimum = (int) ($choice['minimum'] ?? 0);
                $maximum = (int) ($choice['maximum'] ?? 0);
                if ($minimum > $maximum || $minimum < 0 || $maximum > 99) {
                    $errors[] = 'invalid_number_range';
                }
            }
        }

        foreach ($definition['operations'] ?? [] as $operation) {
            if (! is_array($operation) || ! in_array($operation['opcode'] ?? null, self::OPCODES, true)) {
                $errors[] = 'unknown_opcode';

                continue;
            }
            if (in_array($operation['opcode'], ['grant_player_shield', 'grant_affect_hand_banish_tax'], true)
                && (! in_array($operation['expires'] ?? 'controller_next_turn', ['controller_next_turn', 'turn_end'], true)
                    || ! in_array($operation['player'] ?? 'controller', ['controller', 'opponent'], true))) {
                $errors[] = 'invalid_player_shield';
            }
            // ADR-2239: efectos al nombrar, de un vocabulario cerrado.
            if ($operation['opcode'] === 'name_card_effects') {
                $effects = $operation['effects'] ?? null;
                if (! is_array($effects) || $effects === [] || ! array_is_list($effects)) {
                    $errors[] = 'invalid_name_card_effects';
                }
                foreach ((array) $effects as $effect) {
                    $kind = is_array($effect) ? ($effect['kind'] ?? null) : null;
                    $expires = is_array($effect) ? ($effect['expires'] ?? null) : null;
                    if (! match ($kind) {
                        'suppress_abilities' => in_array($expires, ['turn_end', 'permanent', 'controller_next_turn'], true),
                        'shuffle_opponent_controlled' => $expires === null,
                        'play_lock' => in_array($expires, ['opponent_next_turn', 'controller_next_turn'], true),
                        'play_surcharge' => $expires === 'next_turn',
                        default => false,
                    }) {
                        $errors[] = 'invalid_name_card_effects';
                    }
                }
            }
            foreach (['to_zone', 'zone', 'from_zone'] as $zoneField) {
                $preservesBlankGoldZone = $zoneField === 'to_zone'
                    && ($operation['opcode'] ?? null) === 'convert_to_blank_gold'
                    && ($operation[$zoneField] ?? null) === 'same';
                if (isset($operation[$zoneField])
                    && ! $preservesBlankGoldZone
                    && ! in_array($operation[$zoneField], self::ZONES, true)) {
                    $errors[] = 'invalid_zone';
                }
            }
            if (isset($operation['target'])
                && str_starts_with((string) $operation['target'], 'choice:')
                && ! isset($choiceKeys[substr((string) $operation['target'], 7)])) {
                $errors[] = 'unknown_choice_target';
            }
            if (isset($operation['targets'])
                && str_starts_with((string) $operation['targets'], 'choice:')
                && ! isset($choiceKeys[substr((string) $operation['targets'], 7)])) {
                $errors[] = 'unknown_choice_target';
            }
            // Kingu Comandante: el tipo nombrado sale de una elección declarada.
            if (isset($operation['card_type_from_choice'])
                && ! isset($choiceKeys[(string) $operation['card_type_from_choice']])) {
                $errors[] = 'unknown_choice_target';
            }
            if (($operation['opcode'] ?? null) === 'set_orientation'
                && ! in_array($operation['value'] ?? null, ['ready', 'rotated'], true)) {
                $errors[] = 'invalid_orientation';
            }
            // Chemamull ("Roba dos cartas y Descarta una carta"): `before_choices`
            // corre la operación ANTES de abrir las elecciones de la
            // resolución, para que éstas vean el estado ya cambiado (la mano
            // con las cartas robadas). Sólo existe en la vía de disparadas
            // compiladas que difieren sus elecciones a la resolución.
            if (($operation['stage'] ?? null) === 'before_choices'
                && ($triggerType === 'activated'
                    || ($definition['trigger']['choice_timing'] ?? null) !== 'resolution')) {
                $errors[] = 'before_choices_requires_compiled_trigger_with_resolution_choices';
            }
            if (isset($operation['quantity']) && is_int($operation['quantity'])
                && ($operation['quantity'] < 0 || $operation['quantity'] > 50)) {
                $errors[] = 'invalid_quantity';
            }
            if (($operation['opcode'] ?? null) === 'each_player_hand_to'
                && (! is_int($operation['hand_size'] ?? null) || $operation['hand_size'] < 1 || $operation['hand_size'] > 50)) {
                $errors[] = 'invalid_hand_size';
            }
            // Cormac Mac Airt ("Si un oponente Botó tres o más cartas este turno"):
            // `{player: controller|opponent, minimum: 1..50}`.
            if (isset($operation['when_milled_this_turn_at_least'])
                && (! is_array($operation['when_milled_this_turn_at_least'])
                    || ! in_array($operation['when_milled_this_turn_at_least']['player'] ?? null, ['controller', 'opponent'], true)
                    || ! is_int($operation['when_milled_this_turn_at_least']['minimum'] ?? null)
                    || $operation['when_milled_this_turn_at_least']['minimum'] < 1
                    || $operation['when_milled_this_turn_at_least']['minimum'] > 50)) {
                $errors[] = 'invalid_when_milled_this_turn_at_least';
            }
            if (isset($operation['quantity']) && is_array($operation['quantity'])
                && (! in_array($operation['opcode'] ?? null, ['draw_cards', 'mill_cards', 'banish_top_cards'], true)
                    || ! is_array($operation['quantity']['count_query'] ?? null)
                    || $operation['quantity']['count_query'] === []
                    // Manco Cápac: sólo Robar cuenta costes distintos. Iki Balam Lunar:
                    // sólo Botar cuenta tipos de carta distintos.
                    || (isset($operation['quantity']['distinct'])
                        && ! in_array([$operation['quantity']['distinct'], $operation['opcode']], [['cost', 'draw_cards'], ['card_type', 'mill_cards']], true))
                    || ! is_int($operation['quantity']['per_card'] ?? 1)
                    || ($operation['quantity']['per_card'] ?? 1) < 1
                    || ($operation['quantity']['per_card'] ?? 1) > 50)) {
                $errors[] = 'invalid_quantity';
            }
            if (isset($operation['value']) && is_array($operation['value'])
                && (($operation['opcode'] ?? null) !== 'modify_strength'
                    // `count_query` (Bestia de Tara), `milled_this_turn_by` (Shibata Katsuie)
                    // o `from_event` (Ikeda Sen), uno solo.
                    // o `printed_strength_of_target` (Clipeus), uno solo.
                    || count(array_intersect_key($operation['value'], array_flip(['count_query', 'milled_this_turn_by', 'from_event', 'printed_strength_of_target', 'current_strength_of_target']))) !== 1
                    || (isset($operation['value']['printed_strength_of_target']) && $operation['value']['printed_strength_of_target'] !== true)
                    || (isset($operation['value']['current_strength_of_target']) && $operation['value']['current_strength_of_target'] !== true)
                    || (isset($operation['value']['milled_this_turn_by'])
                        && ! in_array($operation['value']['milled_this_turn_by'], ['controller', 'opponent'], true))
                    || (isset($operation['value']['from_event'])
                        && ! in_array($operation['value']['from_event'], ['milled_count'], true))
                    || (isset($operation['value']['count_query'])
                        && (! is_array($operation['value']['count_query']) || $operation['value']['count_query'] === []))
                    // Yamabushi ("por cada tipo de carta"): cuenta tipos distintos del `count_query`.
                    || (isset($operation['value']['distinct'])
                        && (! isset($operation['value']['count_query']) || $operation['value']['distinct'] !== 'card_type'))
                    || ! is_int($operation['value']['per_card'] ?? 1)
                    || abs($operation['value']['per_card'] ?? 1) > 999)) {
                $errors[] = 'invalid_value';
            }
            if (isset($operation['value']) && is_int($operation['value'])
                && abs($operation['value']) > 999) {
                $errors[] = 'counter_limit';
            }
            if (isset($operation['expires']) && ! in_array($operation['expires'], [
                'turn_end',
                // «Durante la Batalla Mitológica» (Dhampir Feroce IMP, ADR-2206).
                'battle_end',
                'next_turn',
                'controller_next_turn',
                'permanent',
                'source_leaves_play',
            ], true)) {
                $errors[] = 'invalid_duration';
            }
        }

        foreach (array_merge(
            (array) ($definition['conditions'] ?? []),
            (array) ($definition['trigger']['fire_conditions'] ?? []),
            (array) ($definition['trigger']['concealed_fire_conditions'] ?? []),
        ) as $condition) {
            if (! in_array($condition['type'] ?? null, [
                'controller_is_active_player',
                'phase_is',
                'step_is',
                'source_zone_is',
                'once_per_turn',
                'controls_race',
                'controls_only_race',
                'controls_minimum_gold',
                'controls_maximum_gold',
                'controls_fewer_gold_than_opponent',
                'controls_no_more_gold_than_opponent',
                'did_not_put_gold_this_turn',
                'opponent_attacked_last_turn',
                'imperio_activated_timing',
                'damage_opportunity_held',
                'opponent_cemetery_not_empty',
                'query_has_cards',
                'query_has_no_cards',
                'controller_hand_at_most',
                'bearer_dealt_damage_this_turn',
                'source_attacked_this_turn', 'source_not_attacked_this_turn', 'source_entered_this_turn',
                'source_dealt_damage_this_turn',
                'bearer_did_not_attack_last_own_turn',
                'controller_played_other_card_this_turn',
                'opponent_put_gold_this_turn_at_least',
                'not_controller_first_turn',
            ], true)) {
                $errors[] = 'unsupported_condition';
            }
        }
        if (($definition['fallback'] ?? null) !== 'manual') {
            $errors[] = 'fallback_must_be_manual';
        }
        if ($this->depth($definition) > 12) {
            $errors[] = 'depth_limit';
        }

        return array_values(array_unique($errors));
    }

    public function hash(array $definition): string
    {
        return hash('sha256', json_encode(
            $definition,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
        ));
    }

    private function depth(array $value): int
    {
        $depth = 1;
        foreach ($value as $item) {
            if (is_array($item)) {
                $depth = max($depth, 1 + $this->depth($item));
            }
        }

        return $depth;
    }
}
