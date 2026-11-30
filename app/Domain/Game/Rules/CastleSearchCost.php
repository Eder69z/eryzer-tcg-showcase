<?php

namespace App\Domain\Game\Rules;

use App\Domain\Game\Effects\ChoiceModes;

/** Classifies searches, never inferring them from card names or printed prose. */
final class CastleSearchCost
{
    /** A modal ability (Gilgamesh) only searches with `castle_search_effect_mode`; without a known mode it doesn't. */
    public static function catalogSearches(array $profile, ?string $effectMode = null): bool
    {
        if (isset($profile['castle_search_effect_mode'])) {
            return $effectMode === $profile['castle_search_effect_mode'];
        }

        return (bool) ($profile['requires_search_choice'] ?? false)
            || (bool) ($profile['search_castle_at_resolution'] ?? false)
            // Raitoboru: la búsqueda depende del Destierro, pero se grava al jugarla.
            || (bool) ($profile['search_castle_if_banished'] ?? false)
            || isset($profile['castle_search'])
            // Águila y Serpiente: "Luego, busca…" siempre, sea cual sea el modo.
            || isset($profile['then_search_castle'])
            || in_array($profile['effect'] ?? '', [
                'search_castle_to_hand', 'discard_search_castle_weapon_free',
                'search_castle_put_in_cemetery', 'search_castle_named_banish',
                'search_castle_banish_up_to', 'search_castle_then_ally_gain_strength_for_turn', 'search_opponent_castle_banish',
                'search_opponent_castle_play_free',
            ], true)
            || (isset($profile['modes']['search_two_cost_one_allies'], $profile['modes']['search_tiamat_ally']));
    }

    /**
     * Okuninushi ("para buscar cartas en su Castillo"): whether the catalog search is
     * in the searcher's own castle. `$side` is the castle declared at activation
     * ("un Castillo": Balor, Espada de Oscuridad); without it, the profile's fixed side.
     */
    public static function catalogSearchesOwnCastle(array $profile, ?string $effectMode = null, ?string $side = null): bool
    {
        if (! self::catalogSearches($profile, $effectMode)) {
            return false;
        }
        if ((bool) ($profile['requires_castle_search_side_choice'] ?? false)) {
            return $side === 'self';
        }
        $default = in_array($profile['effect'] ?? '', [
            'search_opponent_castle_banish', 'search_opponent_castle_play_free',
            'search_castle_banish_up_to', 'search_castle_then_ally_gain_strength_for_turn',
        ], true) ? 'opponent' : 'self';

        return ($profile['castle_search_fixed_side'] ?? $default) === 'self';
    }

    /** Conditions on modes that search the controller's own castle (`castle: self`). */
    public static function ownCastleConditions(array $payload): array
    {
        return self::conditions($payload, ownCastleOnly: true);
    }

    /** Conditions on modes that actually search. An empty condition means always. */
    public static function conditions(array $payload, bool $ownCastleOnly = false): array
    {
        $conditions = [];
        foreach ((array) ($payload['operations'] ?? []) as $operation) {
            if (($operation['opcode'] ?? '') === 'open_castle_search'
                && ! ($operation['cemetery_only'] ?? false)
                && (! $ownCastleOnly || ($operation['castle'] ?? 'opponent') === 'self')
                && ! in_array($operation['action'] ?? '', ['keep_one_banish_rest', 'reveal_top_play_free', 'put_hand_weapon_in_play'], true)) {
                $conditions[] = ($operation['action'] ?? '') === 'put_weapons_on_source' || ($operation['castle_and_cemetery'] ?? false)
                    ? ['choice' => 'nodachi_search_zone', 'equals' => 'castle_and_cemetery']
                    : (array) ($operation['when_choice'] ?? []);
            }
        }
        // Older DSL searches (e.g. Paracelso) select from the castle at resolution.
        foreach ((array) ($payload['choices'] ?? []) as $choice) {
            if (($choice['allow_search_failure'] ?? false)
                && in_array('castle', (array) data_get($choice, 'query.zones', []), true)
                && (! $ownCastleOnly || data_get($choice, 'query.owner') === 'controller')) {
                $conditions[] = (array) ($choice['required_when'] ?? []);
            }
        }

        return array_values(array_unique($conditions, SORT_REGULAR));
    }

    public static function applies(array $conditions, array $selections): bool
    {
        foreach ($conditions as $condition) {
            if ($condition === []) {
                return true;
            }
            // ADR-2250 (pedido 38 del chat 2): modo declarado al jugar. Si las selecciones todavía no
            // traen el evento, la búsqueda puede ocurrir: el coste se cobra.
            if (array_key_exists('declared_mode', $condition)) {
                $modes = data_get($selections, '__event_public.public_payload.declared_modes');
                if ($modes === null || in_array((string) $condition['declared_mode'], array_map('strval', (array) $modes), true)) {
                    return true;
                }

                continue;
            }
            $selected = $selections[(string) ($condition['choice'] ?? '')] ?? null;
            if (array_key_exists('contains', $condition) ? ChoiceModes::contains($selected, $condition['contains'])
                : $selected === ($condition['equals'] ?? null)) {
                return true;
            }
        }

        return false;
    }
}
