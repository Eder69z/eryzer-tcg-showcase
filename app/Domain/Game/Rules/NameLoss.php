<?php

namespace App\Domain\Game\Rules;

/**
 * Perder el nombre (Traición, Eder 2026-10-29, DOC/KEYWORDS_CARTAS.md): un
 * `temporary_effects` de `kind = lose_name` sin vencimiento. Vale mientras esa
 * instancia siga en juego: al (re)entrar se limpia con la pérdida de habilidad
 * (`SourceBoundEffectExpiry::forgetSuppressionOf()`). Una copia sin nombre ya no
 * cuenta para Errante ni para otros límites de copias controladas.
 */
final class NameLoss
{
    public const KIND = 'lose_name';

    /** @param array<string, mixed> $state */
    public static function isNameless(array $state, string $instanceId): bool
    {
        foreach ((array) ($state['temporary_effects'] ?? []) as $effect) {
            if (is_array($effect)
                && ($effect['kind'] ?? null) === self::KIND
                && (string) ($effect['target_instance_id'] ?? '') === $instanceId) {
                return true;
            }
        }

        return false;
    }
}
