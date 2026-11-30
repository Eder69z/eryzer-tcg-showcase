<?php

namespace App\Domain\Game\Rules;

/**
 * Planta de la Juventud ("puedes jugar un Tótem de tu Cementerio pagando su
 * coste") y Templo de Apsu ("puedes jugar un Aliado Bestia de tu Cementerio
 * reduciendo su coste en un Oro, hasta un mínimo de 1"): al resolverse la
 * habilidad queda este permiso para el jugador que la activó. Vale sólo para la
 * versión de estado siguiente a la resolución (mismo criterio que
 * `MatchStackResolver::GRANTED_FREE_PLAY_KEY`): si el jugador hace otra cosa,
 * se pierde. La carta se juega como desde la mano, pagando su coste (DAR FX
 * 6.1) menos `cost_reduction` (DAR FX 6.1.3, con el mínimo de 1 de
 * `ImperioRuntimeRules::cost()`), y la jugada lo consume.
 *
 * Filtro (`cemetery_play` de la habilidad en `CardAbilityCatalog`):
 * `card_type` ('totem', 'aliado' o 'arma'; sin él, Tótem), `race` opcional y, para Milena
 * IMP, `zones` (también la mano) y `minimum_cost`.
 *
 * Duque Rollo ("Si lo haces, puedes jugar un Aliado de tu Cementerio de igual o
 * menor coste que el de esa carta"): lo deja su disparada (`grant_cemetery_play`
 * del DSL) con `max_cost` (coste impreso de la carta Destruida) y
 * `from_resolution`: la jugada es parte de esa resolución, así que, como
 * `GRANTED_FREE_PLAY_KEY`, no la bloquea otra disparada pendiente ni la ventana.
 */
final class CemeteryPlayGrant
{
    public const KEY = 'granted_cemetery_totem_play';

    /**
     * @param  array<string, mixed>  $state
     */
    public static function allows(array $state, string $playerId, string $cardType, ?string $race = null, ?int $cost = null): bool
    {
        $grant = (array) ($state[self::KEY] ?? []);

        return $grant !== []
            && $playerId !== ''
            && (string) ($grant['player_id'] ?? '') === $playerId
            && (int) ($grant['state_version'] ?? -1) === (int) ($state['state_version'] ?? -2)
            && self::matches((array) ($grant['filter'] ?? []), $cardType, $race, $cost);
    }

    /** @param array<string, mixed> $state */
    public static function fromResolution(array $state): bool
    {
        return (bool) data_get($state, self::KEY.'.from_resolution', false);
    }

    /** @param array<string, mixed> $state */
    public static function costReduction(array $state): int
    {
        return max(0, (int) data_get($state, self::KEY.'.filter.cost_reduction', 0));
    }

    /**
     * Milena IMP ("puedes jugar un Arma de tu mano o Cementerio, reduciendo su coste en un
     * Oro, hasta un mínimo de 0", ADR-2184): zonas desde las que vale el permiso
     * (`filter.zones`; sin él, sólo el Cementerio, como Planta y Templo).
     *
     * @param  array<string, mixed>  $filter
     * @return list<string>
     */
    public static function zones(array $filter): array
    {
        $zones = array_values(array_map('strval', (array) ($filter['zones'] ?? [])));

        return $zones === [] ? ['cemetery'] : $zones;
    }

    /** @param array<string, mixed> $state */
    public static function allowsZone(array $state, string $zone): bool
    {
        return in_array($zone, self::zones((array) data_get($state, self::KEY.'.filter', [])), true);
    }

    /**
     * Piso propio de la reducción ("hasta un mínimo de 0", Milena IMP) o null: sin él vale el
     * mínimo de `ImperioRuntimeRules::cost()`.
     *
     * @param  array<string, mixed>  $state
     */
    public static function minimumCost(array $state): ?int
    {
        $minimum = data_get($state, self::KEY.'.filter.minimum_cost');

        return is_numeric($minimum) ? max(0, (int) $minimum) : null;
    }

    /** @param array<string, mixed> $filter */
    public static function matches(array $filter, string $cardType, ?string $race = null, ?int $cost = null): bool
    {
        $type = self::normalize($cardType);
        $wanted = (string) ($filter['card_type'] ?? 'totem');
        if (! str_contains($type, $wanted)) {
            return false;
        }
        // Duque Rollo: coste impreso numérico dentro del tope; sin coste no cumple.
        if (array_key_exists('max_cost', $filter) && ($cost === null || $cost > (int) $filter['max_cost'])) {
            return false;
        }
        $wantedRace = self::normalize((string) ($filter['race'] ?? ''));

        return $wantedRace === '' || self::normalize((string) $race) === $wantedRace;
    }

    private static function normalize(string $value): string
    {
        return strtr(mb_strtolower(trim($value)), ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u']);
    }
}
