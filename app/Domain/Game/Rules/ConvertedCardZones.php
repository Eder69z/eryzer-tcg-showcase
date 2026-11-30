<?php

namespace App\Domain\Game\Rules;

/**
 * Zonas desde las que una carta usa sus habilidades. Un Tótem que Yggdrasil o Palacio
 * Imperial convierten en Aliado por el turno (`CONVERTIR`) pasa a una Línea, pero conserva
 * sus habilidades impresas de Tótem (Eder 16-11-2026, Tesalia convertida en la Fase Final,
 * MCH-38CMN6D). Esas habilidades declaran `support_line`, así que se suma esa zona.
 */
final class ConvertedCardZones
{
    private const LINES = ['defense_line', 'attack_line'];

    /**
     * @param  array<string, mixed>  $metadata
     * @return list<string>
     */
    public static function for(string $zone, array $metadata): array
    {
        $original = mb_strtolower((string) ($metadata['engine_original_card_type'] ?? ''));

        return in_array($zone, self::LINES, true)
            && ($metadata['engine_converted_type'] ?? null) === 'Aliado'
            && str_contains($original, 'tótem')
            ? [$zone, 'support_line']
            : [$zone];
    }

    /**
     * @param  array<string, mixed>  $metadata
     * @param  array<int, string>  $abilityZones
     */
    public static function allows(string $zone, array $metadata, array $abilityZones): bool
    {
        return array_intersect(self::for($zone, $metadata), $abilityZones) !== [];
    }
}
