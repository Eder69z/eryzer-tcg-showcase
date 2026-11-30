<?php

namespace App\Domain\Game\Rules;

/**
 * Aliados que en el turno en curso Destruyeron, Barajaron o Desterraron un Aliado oponente
 * (Cimitarra Sarracena: "si el portador Destruyó, Barajó o Desterró un Aliado oponente"). Se
 * anota el Aliado cuya habilidad resolvió y sacó del juego a un Aliado del rival (al
 * Cementerio, al Castillo o al Destierro) y, en combate, el Aliado que estaba emparejado con
 * el Destruido. Vive en `state_json.turn_ally_removers` y se descarta al cambiar
 * `turn_number`, como `TurnDamageDealers`.
 */
final class TurnAllyRemovers
{
    public const KEY = 'turn_ally_removers';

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
        $added = false;
        foreach ($instanceIds as $instanceId) {
            if ((string) $instanceId !== '') {
                $known[] = (string) $instanceId;
                $added = true;
            }
        }
        if (! $added) {
            return $state;
        }
        $state[self::KEY] = ['turn_number' => $turn, 'instance_ids' => array_values(array_unique($known))];

        return $state;
    }

    /** @param  array<string, mixed>  $state */
    public static function removed(array $state, string $instanceId): bool
    {
        $current = (array) ($state[self::KEY] ?? []);

        return $instanceId !== ''
            && (int) ($current['turn_number'] ?? -1) === (int) ($state['turn_number'] ?? 0)
            && in_array($instanceId, array_map('strval', (array) ($current['instance_ids'] ?? [])), true);
    }

    /**
     * Tras resolver un ítem de la pila: si su fuente es un Aliado y en lo que acaba de pasar
     * salió del juego un Aliado de otro jugador al Cementerio, al Castillo o al Destierro.
     *
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    public static function noteResolution(array $state, ?string $sourceId, ?string $sourceController, bool $sourceIsAlly): array
    {
        if (! $sourceIsAlly || (string) $sourceId === '' || (string) $sourceController === '') {
            return $state;
        }
        foreach ((array) ($state['pending_effect_events'] ?? []) as $event) {
            if (($event['type'] ?? null) === 'card_left_play' && ($event['is_ally'] ?? false)
                && in_array($event['to_zone'] ?? null, ['cemetery', 'castle', 'banishment'], true)
                && (string) ($event['controller_player_id'] ?? '') !== ''
                && (string) ($event['controller_player_id'] ?? '') !== (string) $sourceController) {
                return self::record($state, [(string) $sourceId]);
            }
        }

        return $state;
    }
}
