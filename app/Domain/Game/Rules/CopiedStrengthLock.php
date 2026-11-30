<?php

namespace App\Domain\Game\Rules;

/**
 * Procesión ("todos tus Aliados copian la Fuerza de ese Aliado por el turno [...] y no pueden
 * modificar su Fuerza", Eder 12-11-2026): `COPIAR_FUERZA` + `NO_PUEDE_MODIFICAR_FUERZA` por el
 * turno. En `temporary_effects` quedan, por Aliado afectado, una marca `strength_lock` y, si hubo
 * copia, un establecedor `set_strength` final con `copied_strength`. Con la marca el Aliado no
 * acepta cambios nuevos de Fuerza (`strengthImmune()`); si copió, su Fuerza es la copiada y nada
 * más (sin bonos, Armas ni continuas); si no copió, rige la variante normal (Fuerza impresa).
 * Castigo Lunar ("Todos los Aliados tienen Fuerza 1 y no pueden modificar su Fuerza, hasta la
 * Fase Final") usa la misma pareja con un establecedor final `fixed_strength` de valor 1.
 */
final class CopiedStrengthLock
{
    public const LOCK_KIND = 'strength_lock';

    /** @param array<string, mixed> $state */
    public static function isLocked(array $state, string $instanceId): bool
    {
        return self::find($state, $instanceId, fn (array $effect): bool => ($effect['kind'] ?? null) === self::LOCK_KIND);
    }

    /** @param array<string, mixed> $state */
    public static function hasFixedStrength(array $state, string $instanceId): bool
    {
        return self::find($state, $instanceId, fn (array $effect): bool => ($effect['kind'] ?? null) === 'set_strength'
            && (($effect['copied_strength'] ?? false) === true || ($effect['fixed_strength'] ?? false) === true));
    }

    /**
     * @param  array<string, mixed>  $state
     * @param  callable(array<string, mixed>): bool  $matches
     */
    private static function find(array $state, string $instanceId, callable $matches): bool
    {
        $turn = (int) ($state['turn_number'] ?? 0);
        foreach ((array) ($state['temporary_effects'] ?? []) as $effect) {
            if (is_array($effect)
                && (string) ($effect['target_instance_id'] ?? '') === $instanceId
                && (int) ($effect['created_turn'] ?? -1) === $turn
                && $matches($effect)) {
                return true;
            }
        }

        return false;
    }
}
