<?php

namespace App\Domain\Game\Rules;

/**
 * Ayyappan IMP: «Una vez por turno, puedes mostrar un Aliado Caballero de tu mano para activar la habilidad de un
 * Arma que hayas activado este turno». Guarda, por jugador y turno, qué habilidades de Armas activó (instancia y
 * habilidad, en cualquier zona: FAQ Bestiarium, Ayyappan, p.6) y cuántos usos extra le concedió Ayyappan. Un uso
 * extra deja activar otra vez una de esas habilidades aunque ya se usó este turno; se gasta al activarla. Estado puro.
 */
final class WeaponAbilityReuse
{
    public const USED_KEY = 'weapon_abilities_used_this_turn';

    public const GRANT_KEY = 'weapon_ability_reuse_grants';

    /** @param  array<string, mixed>  $state */
    public static function recordUse(array &$state, string $playerId, string $instanceId, string $abilityId): void
    {
        $turn = (int) ($state['turn_number'] ?? 0);
        if ((int) data_get($state, self::USED_KEY.'.turn', -1) !== $turn) {
            $state[self::USED_KEY] = ['turn' => $turn, 'by_player' => []];
        }
        $key = $instanceId.'|'.$abilityId;
        $used = (array) ($state[self::USED_KEY]['by_player'][$playerId] ?? []);
        if (! in_array($key, $used, true)) {
            $used[] = $key;
        }
        $state[self::USED_KEY]['by_player'][$playerId] = $used;
    }

    /** @param  array<string, mixed>  $state */
    public static function usedAny(array $state, string $playerId): bool
    {
        return self::used($state, $playerId) !== [];
    }

    /** @param  array<string, mixed>  $state */
    public static function grant(array &$state, string $playerId): void
    {
        $turn = (int) ($state['turn_number'] ?? 0);
        if ((int) data_get($state, self::GRANT_KEY.'.turn', -1) !== $turn) {
            $state[self::GRANT_KEY] = ['turn' => $turn, 'by_player' => []];
        }
        $state[self::GRANT_KEY]['by_player'][$playerId] = self::grants($state, $playerId) + 1;
    }

    /** Si `$playerId` puede volver a activar esa habilidad de Arma ya usada este turno. @param  array<string, mixed>  $state */
    public static function canReuse(array $state, string $playerId, string $instanceId, string $abilityId): bool
    {
        return self::grants($state, $playerId) > 0 && in_array($instanceId.'|'.$abilityId, self::used($state, $playerId), true);
    }

    /** @param  array<string, mixed>  $state */
    public static function consume(array &$state, string $playerId): void
    {
        if (self::grants($state, $playerId) > 0) {
            $state[self::GRANT_KEY]['by_player'][$playerId] = self::grants($state, $playerId) - 1;
        }
    }

    /**
     * @param  array<string, mixed>  $state
     * @return list<string>
     */
    private static function used(array $state, string $playerId): array
    {
        if ((int) data_get($state, self::USED_KEY.'.turn', -1) !== (int) ($state['turn_number'] ?? 0)) {
            return [];
        }

        return array_values(array_map('strval', (array) data_get($state, self::USED_KEY.'.by_player.'.$playerId, [])));
    }

    /** @param  array<string, mixed>  $state */
    private static function grants(array $state, string $playerId): int
    {
        if ((int) data_get($state, self::GRANT_KEY.'.turn', -1) !== (int) ($state['turn_number'] ?? 0)) {
            return 0;
        }

        return (int) data_get($state, self::GRANT_KEY.'.by_player.'.$playerId, 0);
    }
}
