<?php

namespace App\Domain\Game\Effects;

use App\Domain\Game\Enums\GameFormat;

/**
 * Separación de la automatización por formato (REIMPLEMENTACION_IMPERIO.md, B7; ADR-2162).
 *
 * Cada paquete de `resources/game-effects/` pertenece a un solo formato, y cada definición
 * declara ese formato en `identity.format`, usa su prefijo de clave y, si se identifica por
 * `master_slug`, un slug de su formato. Así una clave de Imperio nunca resuelve una carta FX
 * ni al revés. `imperio-v1` todavía no tiene definiciones: el directorio nace con la primera
 * carta de Imperio (B8).
 */
final class EffectPackFormat
{
    private const PACKS = [
        'furia-extendido-v1' => GameFormat::FuriaExtendido,
        'imperio-v1' => GameFormat::Imperio,
    ];

    public static function forPack(string $pack): ?GameFormat
    {
        return self::PACKS[$pack] ?? null;
    }

    /** Prefijo de `effect_key` del formato (las 1.047 de FX ya lo usan). */
    public static function keyPrefix(GameFormat $format): string
    {
        return match ($format) {
            GameFormat::FuriaExtendido => 'fx.',
            GameFormat::Imperio => 'imp.',
        };
    }

    /**
     * Imperio exige `imp.` (deja fuera el piloto archivado `imperio.166_*`, ADR-1016) y
     * ninguna clave de otro formato puede usar `imp.` ni `imperio.`. En FX no se exige `fx.`
     * para no cambiar las claves `test.` de pruebas FX existentes.
     */
    public static function keyMatches(string $effectKey, GameFormat $format): bool
    {
        if ($format === GameFormat::Imperio) {
            return str_starts_with($effectKey, self::keyPrefix(GameFormat::Imperio));
        }

        return ! str_starts_with($effectKey, self::keyPrefix(GameFormat::Imperio)) && ! str_starts_with($effectKey, 'imperio.');
    }

    /**
     * Si el `master_slug` corresponde al formato: Imperio sólo `-imp`; FX nunca `-imp`
     * (las impresiones FX terminan en `-fx`, con alias como `-ant-fx`).
     */
    public static function slugMatches(string $masterSlug, GameFormat $format): bool
    {
        $isImperioSlug = str_ends_with(mb_strtolower($masterSlug), '-imp');

        return $format === GameFormat::Imperio ? $isImperioSlug : ! $isImperioSlug;
    }
}
