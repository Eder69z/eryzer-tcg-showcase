<?php

namespace App\Domain\Game\Rules;

/**
 * Aliados declarados atacantes en el turno en curso (Ciempiés Gigante: "si atacó
 * este turno"). Atacó quien fue declarado atacante (DAR FX 7.C.1 p.23), aunque
 * después lo quiten del combate. Vive en `state_json.turn_attackers` y se descarta
 * al cambiar `turn_number`, igual que `TurnDamageDealers`.
 *
 * Uchigatana ("si el portador no atacó en tu último turno") mira además los
 * atacantes del último turno terminado de cada jugador (`turn_attackers_by_player`),
 * que `MatchTurnService::endTurn()` fija con `closeTurn()` al pasar el turno (vacío si
 * no atacó nadie). No depende de `turn_number`: en FX la Vigilia siguiente empieza en
 * la misma petición que cierra el turno, antes de guardar el estado nuevo.
 */
final class TurnAttackers
{
    public const KEY = 'turn_attackers';

    public const BY_PLAYER_KEY = 'turn_attackers_by_player';

    /**
     * @param  array<string, mixed>  $state
     * @param  iterable<mixed>  $instanceIds
     * @return array<string, mixed>
     */
    public static function record(array $state, iterable $instanceIds): array
    {
        $turn = (int) ($state['turn_number'] ?? 0);
        $current = (array) ($state[self::KEY] ?? []);
        $known = (int) ($current['turn_number'] ?? -1) === $turn
            ? array_map('strval', (array) ($current['instance_ids'] ?? []))
            : [];
        foreach ($instanceIds as $instanceId) {
            if ((string) $instanceId !== '') {
                $known[] = (string) $instanceId;
            }
        }
        if ($known === []) {
            return $state;
        }
        $state[self::KEY] = ['turn_number' => $turn, 'instance_ids' => array_values(array_unique($known))];

        return $state;
    }

    /** @param  array<string, mixed>  $state */
    public static function attacked(array $state, string $instanceId): bool
    {
        $current = (array) ($state[self::KEY] ?? []);

        return $instanceId !== ''
            && (int) ($current['turn_number'] ?? -1) === (int) ($state['turn_number'] ?? 0)
            && in_array($instanceId, array_map('strval', (array) ($current['instance_ids'] ?? [])), true);
    }

    /**
     * Fija los atacantes del turno que termina como el último turno de `$playerId`.
     *
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    public static function closeTurn(array $state, string $playerId): array
    {
        $current = (array) ($state[self::KEY] ?? []);
        $state[self::BY_PLAYER_KEY][$playerId] = (int) ($current['turn_number'] ?? -1) === (int) ($state['turn_number'] ?? 0)
            ? array_values(array_map('strval', (array) ($current['instance_ids'] ?? [])))
            : [];

        return $state;
    }

    /** @param  array<string, mixed>  $state */
    public static function attackedInLastTurnOf(array $state, string $playerId, string $instanceId): bool
    {
        return $instanceId !== ''
            && in_array($instanceId, array_map('strval', (array) ($state[self::BY_PLAYER_KEY][$playerId] ?? [])), true);
    }
}
