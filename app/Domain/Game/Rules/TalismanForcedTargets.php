<?php

namespace App\Domain\Game\Rules;

/**
 * `OBJETIVO_OBLIGATORIO_DE_TALISMANES` (Conall Cernach, `146_017`): "Cuando tu oponente juegue un
 * Talismán, debe elegir a este Aliado como uno de sus objetivos". Es una continua (DAR FX 4.3
 * p.12), no una disparada: no usa la pila, restringe la elección de Objetivos del Talismán al
 * jugarlo (DAR FX 6.4 pp.20-21). Reglas (Eder 12-11-2026, ver `DOC/KEYWORDS_CARTAS.md`):
 *
 * - Sólo obliga si la carta es un Objetivo legal de alguna parte del Talismán. Las listas de
 *   candidatos ya traen esa legalidad (tipo, bando, coste, Indestructible, Mordred, Oro de
 *   Wakizashi que no se puede pagar), así que basta con mirar si la carta está en ellas.
 * - El modo es libre: sólo cuentan las partes del modo elegido.
 * - Con varias copias, debe elegir todas las que quepan entre los Objetivos.
 * - Una parte opcional ("puedes...") que no se usa no obliga.
 *
 * Con una sola parte de un Objetivo, la lista de candidatos se reduce a las cartas obligadas: el
 * tablero sólo resalta esas (y elige sola si es una). Con varias partes o varios Objetivos no se
 * puede reducir sin impedir elecciones legales; ahí manda `playViolation()` en el servidor.
 */
final class TalismanForcedTargets
{
    /** Contexto: `instance_id => nombre` de las cartas del rival que obligan (`ImperioMatchFacts`). */
    public const CONTEXT_KEY = 'talisman_forced_targets';

    /** Perfil en `CardContinuousEffectCatalog`. */
    public const PROFILE_KEY = 'opponent_talismans_must_target_self';

    /** Extra de la acción: las cartas obligadas que son candidatas de esta jugada (`id => nombre`). */
    public const ACTION_KEY = 'talisman_forced_targets';

    /** Listas de un solo Objetivo de una jugada normal y los requisitos que las usan. */
    private const PLAY_SINGLE_LISTS = [
        'destroyable_opponent_permanent_ids' => ['requires_destroy_choice', 'requires_banish_choice'],
        'shuffleable_opponent_ally_ids' => ['requires_shuffle_choice'],
        'top_of_castle_target_ids' => ['requires_top_of_castle_choice'],
        'top_of_castle_opponent_ally_ids' => ['requires_top_of_castle_choice'],
        'attacking_ally_ids' => ['requires_attacking_ally_choice'],
        'any_zone_banish_target_ids' => ['requires_any_zone_banish_choice'],
        'ally_in_play_candidate_ids' => ['requires_ally_in_play_choice'],
    ];

    /** Modos con un Objetivo en juego y su lista de candidatos. */
    private const MODAL_SINGLE_LISTS = [
        'bounce_ally' => 'bounceable_opponent_ally_ids',
        'destroy_non_gold' => 'modal_destroyable_ids',
        'banish_opponent_non_gold' => 'modal_banishable_ids',
        'cancel_attack' => 'cancel_attack_ally_ids',
        // Hijos de Lir: "Baraja un Aliado oponente".
        'shuffle_opponent_ally' => 'modal_shuffle_ally_ids',
        // Hain: "Baraja un Tótem en juego".
        'shuffle_totem_in_play' => 'modal_shuffle_totem_ids',
    ];

    /** Castigo de Ra: modo con hasta N Objetivos (`shuffle_target_ids`). */
    private const MODAL_MULTI_MODE = 'shuffle_opponent_allies_draw';

    /** Listas de un Objetivo de las respuestas (`ImperioResponseEligibility`). */
    private const RESPONSE_LISTS = ['bounceable_opponent_ally_ids', 'destroyable_opponent_permanent_ids', 'protectable_ally_ids'];

    /**
     * @param  array<string, mixed>  $action  acción `play` de `CardEligibilityEvaluator`
     * @param  array<string, string>  $forced  `instance_id => nombre`
     * @return array<string, mixed>
     */
    public static function restrictPlayAction(array $action, array $forced): array
    {
        $forced = self::normalize($forced);
        if ($forced === []) {
            return $action;
        }
        $relevant = array_intersect_key($forced, array_flip(self::playCandidateIds($action)));
        if ($relevant === []) {
            return $action;
        }
        $action[self::ACTION_KEY] = $relevant;
        if (self::simultaneousTargetParts($action) > 1) {
            return $action;
        }
        $lists = array_keys(array_filter(self::PLAY_SINGLE_LISTS, fn (array $flags): bool => self::anyFlag($action, $flags)));
        if (($action['requires_shuffle_choice'] ?? false) !== true) {
            $lists = array_values(array_diff($lists, ['shuffleable_opponent_ally_ids']));
        }
        // Raitoboru: con su lista propia, la de Destruir no es Objetivo.
        if (($action['requires_any_zone_banish_choice'] ?? false) === true && ($action['requires_destroy_choice'] ?? false) !== true) {
            $lists = array_values(array_diff($lists, ['destroyable_opponent_permanent_ids']));
        }
        foreach (self::MODAL_SINGLE_LISTS as $mode => $list) {
            if (isset(((array) ($action['modal_modes'] ?? []))[$mode])) {
                $lists[] = $list;
            }
        }
        foreach ($lists as $list) {
            $action[$list] = self::restrictList((array) ($action[$list] ?? []), array_keys($relevant));
        }

        return $action;
    }

    /**
     * Respuestas Talismán con un Objetivo en juego (Morir de Pie, Sacrificio de Nanna, Campeón de
     * Dioses): cada una tiene a lo sumo una parte así, así que se reduce siempre.
     *
     * @param  array<string, mixed>  $action
     * @param  array<string, string>  $forced
     * @return array<string, mixed>
     */
    public static function restrictResponseAction(array $action, array $forced): array
    {
        $forced = self::normalize($forced);
        $candidates = [];
        foreach (self::RESPONSE_LISTS as $list) {
            $candidates = [...$candidates, ...array_map('strval', (array) ($action[$list] ?? []))];
        }
        $relevant = array_intersect_key($forced, array_flip($candidates));
        if ($relevant === []) {
            return $action;
        }
        $action[self::ACTION_KEY] = $relevant;
        foreach (self::RESPONSE_LISTS as $list) {
            if (array_key_exists($list, $action)) {
                $action[$list] = self::restrictList((array) $action[$list], array_keys($relevant));
            }
        }

        return $action;
    }

    /**
     * Comprobación del servidor sobre los Objetivos reales de la jugada. `$chosen` lleva, por
     * parte, el id o los ids elegidos: `destroy`, `banish`, `shuffle`, `multi`, `top`,
     * `attacking`, `cancel_attacking`, `ally_in_play`, `second_ally_in_play`, `bounce`,
     * `kenjutsu` y `swap_opponent`.
     *
     * @param  array<string, mixed>  $action  acción `play` ya evaluada por el servidor
     * @param  list<string>  $chosenModes
     * @param  array<string, string|list<string>|null>  $chosen
     * @return list<string> ids obligados que faltan (vacío si la jugada cumple)
     */
    public static function playViolation(array $action, array $chosenModes, array $chosen): array
    {
        $forced = array_map('strval', array_keys((array) ($action[self::ACTION_KEY] ?? [])));
        if ($forced === []) {
            return [];
        }

        return self::missing($forced, self::playSlots($action, $chosenModes, $chosen));
    }

    /**
     * @param  list<string>  $forced
     * @param  list<array{candidates: list<string>, chosen: list<string>, capacity: int, fits?: callable(list<string>): bool}>  $slots
     * @return list<string>
     */
    public static function missing(array $forced, array $slots): array
    {
        $missing = [];
        foreach ($slots as $index => $slot) {
            $others = [];
            foreach ($slots as $otherIndex => $other) {
                if ($otherIndex !== $index) {
                    $others = [...$others, ...$other['chosen']];
                }
            }
            $open = array_values(array_diff(array_intersect($forced, $slot['candidates']), $others));
            if ($open === []) {
                continue;
            }
            $have = count(array_intersect($slot['chosen'], $open));
            $need = min(count($open), max(0, $slot['capacity']));
            if (isset($slot['fits'])) {
                while ($need > $have && ! self::someSubsetFits($open, $need, $slot['fits'])) {
                    $need--;
                }
            }
            if ($have < $need) {
                $missing = [...$missing, ...array_diff($open, $slot['chosen'])];
            }
        }

        return array_values(array_unique($missing));
    }

    /** Mensaje del servidor cuando falta una carta obligada. @param list<string> $names */
    public static function message(array $names): string
    {
        $names = array_values(array_unique(array_filter($names)));
        $label = $names === [] ? 'Conall Cernach' : implode(' y ', $names);

        return 'Debes elegir a '.$label.' como uno de los Objetivos de este Talismán.';
    }

    /**
     * @param  array<string, mixed>  $action
     * @param  list<string>  $modes
     * @param  array<string, mixed>  $chosen
     * @return list<array{candidates: list<string>, chosen: list<string>, capacity: int, fits?: callable(list<string>): bool}>
     */
    private static function playSlots(array $action, array $modes, array $chosen): array
    {
        $ids = fn (string $key): array => array_values(array_filter(array_map('strval', (array) ($chosen[$key] ?? [])), fn (string $id): bool => $id !== ''));
        $list = fn (string $key): array => array_map('strval', (array) ($action[$key] ?? []));
        $flag = fn (string $key): bool => ($action[$key] ?? false) === true;
        $mode = fn (string $key): bool => in_array($key, $modes, true);
        $slots = [];
        $add = function (array $candidates, array $picked, int $capacity, ?callable $fits = null) use (&$slots): void {
            $slots[] = ['candidates' => $candidates, 'chosen' => $picked, 'capacity' => $capacity] + ($fits !== null ? ['fits' => $fits] : []);
        };

        if ($flag('requires_destroy_choice')) {
            $add($list('destroyable_opponent_permanent_ids'), $ids('destroy'), 1);
        } elseif ($mode('destroy_non_gold')) {
            $add($list('modal_destroyable_ids'), $ids('destroy'), 1);
        }
        if ($flag('requires_any_zone_banish_choice')) {
            $add($list('any_zone_banish_target_ids'), $ids('banish'), 1);
        } elseif ($flag('requires_banish_choice')) {
            $add($list('destroyable_opponent_permanent_ids'), $ids('banish'), 1);
        } elseif ($mode('banish_opponent_non_gold')) {
            $add($list('modal_banishable_ids'), $ids('banish'), 1);
        }
        if ($flag('requires_shuffle_choice')) {
            $add($list('shuffleable_opponent_ally_ids'), $ids('shuffle'), 1);
        } elseif ($mode('shuffle_opponent_ally')) {
            $add($list('modal_shuffle_ally_ids'), $ids('shuffle'), 1);
        } elseif ($mode('shuffle_totem_in_play')) {
            $add($list('modal_shuffle_totem_ids'), $ids('shuffle'), 1);
        }
        if ($flag('requires_multi_shuffle_choice') || $mode(self::MODAL_MULTI_MODE)) {
            $costs = (array) ($action['shuffle_candidate_costs'] ?? []);
            $names = (array) ($action['shuffle_candidate_names'] ?? []);
            $maximumTotal = (int) ($action['shuffle_maximum_total_cost'] ?? 0);
            $sameName = $flag('multi_target_same_name');
            $add($list('shuffle_target_ids'), $ids('multi'), max(1, (int) ($action['shuffle_maximum_targets'] ?? 1)),
                function (array $set) use ($costs, $names, $maximumTotal, $sameName): bool {
                    if ($maximumTotal > 0 && array_sum(array_map(fn (string $id): int => (int) ($costs[$id] ?? 0), $set)) > $maximumTotal) {
                        return false;
                    }

                    return ! $sameName || count(array_unique(array_map(fn (string $id): string => mb_strtolower((string) ($names[$id] ?? $id)), $set))) <= 1;
                });
        }
        if ($flag('requires_top_of_castle_choice')) {
            $add($list('top_of_castle_target_ids'), $ids('top'), 1);
        }
        if ($flag('requires_attacking_ally_choice')) {
            $add($list('attacking_ally_ids'), $ids('attacking'), 1);
        }
        if ($ids('cancel_attacking') !== []) {
            $add($list($mode('cancel_attack') ? 'cancel_attack_ally_ids' : 'opponent_attacking_ally_ids'), $ids('cancel_attacking'), 1);
        }
        if ($flag('requires_ally_in_play_choice')) {
            $add($list('ally_in_play_candidate_ids'), $ids('ally_in_play'), 1);
        }
        if ($ids('second_ally_in_play') !== []) {
            $add($list('ally_in_play_candidate_ids'), $ids('second_ally_in_play'), 1);
        }
        if ($mode('bounce_ally')) {
            $add($list('bounceable_opponent_ally_ids'), $ids('bounce'), 1);
        }
        if ($flag('requires_weapon_ally_shuffle_choice')) {
            $add($list('shuffleable_opponent_ally_ids'), $ids('kenjutsu'), count($ids('kenjutsu')));
        }
        if ($flag('requires_control_swap_choice')) {
            $swap = (array) ($action['control_swap_candidates'] ?? []);
            $ownTypes = array_values(array_unique(array_map('strval', (array) ($swap['own'] ?? []))));
            $opponent = array_keys(array_filter((array) ($swap['opponent'] ?? []), fn ($type): bool => in_array((string) $type, $ownTypes, true)));
            $add(array_map('strval', $opponent), $ids('swap_opponent'), 1);
        }

        return $slots;
    }

    /** @param array<string, mixed> $action */
    private static function simultaneousTargetParts(array $action): int
    {
        $flag = fn (string $key): bool => ($action[$key] ?? false) === true;
        if ($flag('requires_multi_shuffle_choice') || $flag('requires_weapon_ally_shuffle_choice')
            || $flag('requires_control_swap_choice') || $flag('requires_second_ally_in_play_choice')) {
            return 2;
        }
        $parts = (int) ($flag('requires_destroy_choice') || $flag('requires_banish_choice') || $flag('requires_any_zone_banish_choice'))
            + (int) $flag('requires_shuffle_choice')
            + (int) $flag('requires_top_of_castle_choice')
            + (int) $flag('requires_attacking_ally_choice')
            // Acechar: el bonus opcional "puedes cancelar el ataque de un Aliado oponente".
            + (int) ($flag('requires_attacking_ally_choice') && (int) ($action['cancel_bonus_ally_maximum_cost'] ?? 0) > 0)
            + (int) $flag('requires_ally_in_play_choice');
        $modes = (array) ($action['modal_modes'] ?? []);
        $modalParts = count(array_intersect_key($modes, self::MODAL_SINGLE_LISTS)) + (int) isset($modes[self::MODAL_MULTI_MODE]);
        if ($modalParts > 0) {
            if (isset($modes[self::MODAL_MULTI_MODE]) && $parts > 0) {
                return 2;
            }
            $parts += min(max(1, (int) ($action['modal_modes_maximum'] ?? 1)), $modalParts);
        }

        return $parts;
    }

    /**
     * @param  array<string, mixed>  $action
     * @return list<string>
     */
    private static function playCandidateIds(array $action): array
    {
        // Varias listas viajan siempre en la acción: sólo cuentan las de las partes que usa la carta.
        $flag = fn (string $key): bool => ($action[$key] ?? false) === true;
        $modes = (array) ($action['modal_modes'] ?? []);
        $lists = array_keys(array_filter(self::PLAY_SINGLE_LISTS, fn (array $flags): bool => self::anyFlag($action, $flags)));
        if (! $flag('requires_shuffle_choice')) {
            $lists = array_diff($lists, ['shuffleable_opponent_ally_ids']);
        }
        if ($flag('requires_any_zone_banish_choice') && ! $flag('requires_destroy_choice')) {
            $lists = array_diff($lists, ['destroyable_opponent_permanent_ids']);
        }
        foreach (self::MODAL_SINGLE_LISTS as $mode => $list) {
            if (isset($modes[$mode])) {
                $lists[] = $list;
            }
        }
        if ($flag('requires_multi_shuffle_choice') || isset($modes[self::MODAL_MULTI_MODE])) {
            $lists[] = 'shuffle_target_ids';
        }
        if ($flag('requires_attacking_ally_choice') && (int) ($action['cancel_bonus_ally_maximum_cost'] ?? 0) > 0) {
            $lists[] = 'opponent_attacking_ally_ids';
        }
        if ($flag('requires_weapon_ally_shuffle_choice')) {
            $lists[] = 'shuffleable_opponent_ally_ids';
        }
        $ids = [];
        foreach ($lists as $list) {
            $ids = [...$ids, ...array_map('strval', (array) ($action[$list] ?? []))];
        }
        if ($flag('requires_control_swap_choice')) {
            $ids = [...$ids, ...array_map('strval', array_keys((array) data_get($action, 'control_swap_candidates.opponent', [])))];
        }

        return array_values(array_unique($ids));
    }

    /**
     * @param  list<string>  $list
     * @param  list<string>  $forcedIds
     * @return list<string>
     */
    private static function restrictList(array $list, array $forcedIds): array
    {
        $list = array_map('strval', $list);
        $kept = array_values(array_intersect($list, $forcedIds));

        return $kept === [] ? array_values($list) : $kept;
    }

    /** @param array<string, mixed> $action @param list<string> $flags */
    private static function anyFlag(array $action, array $flags): bool
    {
        foreach ($flags as $flag) {
            if (($action[$flag] ?? false) === true) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<array-key, mixed>  $forced
     * @return array<string, string>
     */
    private static function normalize(array $forced): array
    {
        $normalized = [];
        foreach ($forced as $id => $name) {
            $normalized[(string) $id] = (string) $name;
        }

        return $normalized;
    }

    /** @param list<string> $pool @param callable(list<string>): bool $fits */
    private static function someSubsetFits(array $pool, int $size, callable $fits): bool
    {
        if ($size <= 0) {
            return true;
        }
        $search = function (int $start, array $picked) use (&$search, $pool, $size, $fits): bool {
            if (count($picked) === $size) {
                return $fits($picked);
            }
            for ($i = $start; $i < count($pool); $i++) {
                if ($search($i + 1, [...$picked, $pool[$i]])) {
                    return true;
                }
            }

            return false;
        };

        return $search(0, []);
    }
}
