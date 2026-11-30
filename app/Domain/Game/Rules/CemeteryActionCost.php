<?php

namespace App\Domain\Game\Rules;

/**
 * Oni No Reiki: classifies actions that Barajar or Desterrar cards from a cemetery
 * (effects and costs), the same way `CastleSearchCost` classifies searches; Templo
 * Honno-ji: the `raise*` methods classify those that Subir from a cemetery to the
 * hand. Never inferred from card names or printed prose.
 */
final class CemeteryActionCost
{
    private const ABILITY_EFFECTS = [
        'banish_and_or_shuffle_cemetery_cards', 'banish_or_shuffle_any_cemetery_card',
        'shuffle_own_cemetery_or_banish_opponent_cemetery', 'shuffle_cemetery_by_totem_cost_maybe_draw',
        'shuffle_self_from_cemetery', 'shuffle_cemetery_by_controlled_allies_then_draw',
    ];

    private const PLAY_MODES = ['shuffle_cemetery', 'shuffle_own_cemetery', 'banish_cemetery', 'shuffle_and_or_banish_cemeteries'];

    /**
     * Catalog ability. `$sourceZone` is where the source was when activated (a
     * "Desterrarlo de tu Cementerio" cost only counts from the cemetery);
     * `$costCardInCemetery` is false when a mixed cost card (Iqi Balam) was paid from play.
     */
    public static function catalogAbility(array $ability, ?string $effectMode = null, ?string $sourceZone = null, ?bool $costCardInCemetery = null): bool
    {
        if (isset($ability['cemetery_choice_effect_mode']) && $effectMode === $ability['cemetery_choice_effect_mode']) {
            return true;
        }
        $effect = (string) ($ability['effect'] ?? '');
        if (in_array($effect, self::ABILITY_EFFECTS, true) || str_starts_with($effect, 'banish_cemetery_card_then_')
            || ($ability['requires_cemetery_banish_and_or_shuffle_choice'] ?? false)
            || ($ability['requires_any_cemetery_banish_or_shuffle_choice'] ?? false)
            // A deferred choice still banishes from the cemetery: milling first
            // does not exempt the ability from its announcement-time cost.
            || (int) ($ability['banish_milled_maximum'] ?? 0) > 0) {
            return true;
        }
        $fromCemetery = $sourceZone !== null
            ? $sourceZone === 'cemetery'
            : (array) ($ability['zones'] ?? []) === ['cemetery'];
        if ($fromCemetery && (($ability['banish_self_cost'] ?? false) || ($ability['shuffle_self_cost'] ?? false))) {
            return true;
        }

        return ($ability['cemetery_card_cost'] ?? false)
            && ! ($ability['cemetery_cost_controlled_only'] ?? false)
            && ($costCardInCemetery ?? true);
    }

    /** Catalog play (`CardPlayCatalog`), with the chosen modes and cemetery choices. */
    public static function catalogPlay(array $entry, array $modes = [], bool $optionalCemeteryChosen = false): bool
    {
        // Dokujin no Jutsu: su elección de Cementerio sólo Sube (Templo Honno-ji, no Oni No Reiki).
        return (($entry['requires_cemetery_choice'] ?? false) && (array) ($entry['cemetery_choice_verbs'] ?? []) !== ['return_to_hand'])
            || ($entry['requires_own_cemetery_shuffle_choice'] ?? false)
            || ($entry['effect'] ?? '') === 'each_player_sacrifice'
            || array_intersect(self::PLAY_MODES, $modes) !== []
            // Kage-Gakure Jutsu y Batalla de Mag Tuired: Barajar del propio Cementerio por tipo.
            || preg_grep('/^shuffle_own_cemetery_type_/', array_map('strval', $modes)) !== []
            || (($entry['optional_cemetery_banish_and_or_shuffle_choice'] ?? false) && $optionalCemeteryChosen)
            // Raitoboru: sólo cuando el Objetivo elegido está en un Cementerio.
            || (($entry['requires_any_zone_banish_choice'] ?? false) && $optionalCemeteryChosen);
    }

    /** Templo Honno-ji: modes that Subir a card from a cemetery to the hand (DAR FX 8.23). */
    public const RAISE_PLAY_MODES = ['return_own_cemetery_to_hand'];

    /**
     * Templo Honno-ji ("subir cartas de los Cementerios a la mano cuesta un Oro
     * adicional"): catalog abilities that Subir from a cemetery, itself included.
     * A modal ability (Behemoth, Nammu) only with its `cemetery_card_effect_mode`.
     */
    public static function catalogAbilityRaises(array $ability, ?string $effectMode = null): bool
    {
        // Piedra Asesina: its several-card raise mode.
        if (isset($ability['cemetery_return_effect_mode'])) {
            return $effectMode === $ability['cemetery_return_effect_mode'];
        }
        if (isset($ability['cemetery_card_effect_mode'])) {
            return $effectMode === $ability['cemetery_card_effect_mode'];
        }

        return in_array($ability['effect'] ?? '', ['return_self_and_draw', 'return_chosen_cemetery_card'], true);
    }

    /** Templo Honno-ji: catalog plays that always Subir a chosen cemetery card (Dokujin no Jutsu). */
    public static function catalogPlayAlwaysRaises(array $entry): bool
    {
        return ($entry['requires_cemetery_choice'] ?? false)
            && (array) ($entry['cemetery_choice_verbs'] ?? []) === ['return_to_hand'];
    }

    /** Templo Honno-ji: catalog plays whose chosen modes Subir from a cemetery. */
    public static function catalogPlayRaises(array $modes): bool
    {
        return array_intersect(self::RAISE_PLAY_MODES, $modes) !== [];
    }

    /**
     * Templo Honno-ji in JSON payloads: operations that move to the hand a chosen
     * cemetery card, or the source itself from the cemetery (`target: source`).
     * Same shape as `conditions()`; `target` is '' for the source.
     *
     * @return list<array{when: array, target: string}>
     */
    public static function raiseConditions(array $payload): array
    {
        $choices = collect((array) ($payload['choices'] ?? []))->keyBy(fn ($choice): string => (string) ($choice['key'] ?? ''));
        $sourceInCemetery = in_array('cemetery', (array) data_get($payload, 'trigger.source_zones', []), true);
        $conditions = [];
        foreach ((array) ($payload['operations'] ?? []) as $operation) {
            if (! in_array($operation['opcode'] ?? '', ['move_card', 'move_cards'], true) || ($operation['to_zone'] ?? '') !== 'hand') {
                continue;
            }
            $when = (array) ($operation['when_choice'] ?? []);
            // Trono de Pureza (`has_value`): the optional target itself gates the move.
            if (array_key_exists('has_value', $when)) {
                $when = [];
            }
            foreach ([...(array) ($operation['targets'] ?? []), $operation['target'] ?? null] as $target) {
                if ($target === 'source' && $sourceInCemetery) {
                    $conditions[] = ['when' => $when, 'target' => ''];
                } elseif (is_string($target) && str_starts_with($target, 'choice:')
                    && in_array('cemetery', (array) data_get($choices->get(substr($target, 7), []), 'query.zones', []), true)) {
                    $conditions[] = ['when' => $when, 'target' => substr($target, 7)];
                }
            }
        }

        return array_values(array_unique($conditions, SORT_REGULAR));
    }

    /**
     * JSON payload: the choices whose cemetery cards an operation moves to the castle
     * or banishment, with the mode that gates it (`when` empty means always).
     *
     * @return list<array{when: array, target: string}>
     */
    public static function conditions(array $payload): array
    {
        $choices = collect((array) ($payload['choices'] ?? []))->keyBy(fn ($choice): string => (string) ($choice['key'] ?? ''));
        $conditions = [];
        foreach ((array) ($payload['operations'] ?? []) as $operation) {
            $opcode = (string) ($operation['opcode'] ?? '');
            if ($opcode !== 'shuffle_cards_into_castle'
                && ! (in_array($opcode, ['move_card', 'move_cards'], true) && in_array($operation['to_zone'] ?? '', ['castle', 'banishment'], true))) {
                continue;
            }
            foreach ([...(array) ($operation['targets'] ?? []), $operation['target'] ?? null] as $target) {
                if (! is_string($target) || ! str_starts_with($target, 'choice:')) {
                    continue;
                }
                if (in_array('cemetery', (array) data_get($choices->get(substr($target, 7), []), 'query.zones', []), true)) {
                    $conditions[] = ['when' => (array) ($operation['when_choice'] ?? []), 'target' => substr($target, 7)];
                }
            }
        }

        return array_values(array_unique($conditions, SORT_REGULAR));
    }
}
