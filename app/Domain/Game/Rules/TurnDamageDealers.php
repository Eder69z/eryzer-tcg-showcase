<?php

namespace App\Domain\Game\Rules;

/**
 * Cartas que hicieron daño en el turno en curso (Punzón de Hueso: "si el
 * portador hizo daño este turno"). Daño es el de combate al Castillo y el
 * Directo (Botar, DAR FX 8.6 p.27): los mismos eventos que ya disparan "cuando
 * haga daño" (`CombatDamageDealt`/`DirectDamageDealt`). Vive en
 * `state_json.turn_damage_dealers` y se descarta al cambiar `turn_number`.
 */
final class TurnDamageDealers
{
    public const KEY = 'turn_damage_dealers';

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
    public static function dealtDamage(array $state, string $instanceId): bool
    {
        $current = (array) ($state[self::KEY] ?? []);

        return $instanceId !== ''
            && (int) ($current['turn_number'] ?? -1) === (int) ($state['turn_number'] ?? 0)
            && in_array($instanceId, array_map('strval', (array) ($current['instance_ids'] ?? [])), true);
    }
}
