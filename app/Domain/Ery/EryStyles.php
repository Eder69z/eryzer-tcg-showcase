<?php

namespace App\Domain\Ery;

/**
 * Estilos de juego de Ery (ADR-1167) y cuál usa en cada momento (ADR-1189).
 *
 * Cada estilo es un juego de perillas de `EryProfile`. Antes Ery sorteaba uno por partida
 * (muestreo de Thompson); Eder (09-11-2026): "se tiene que ajustar durante la partida".
 * Ahora lo elige en cada decisión según la carrera de daño (`situational`): presiona si
 * la va ganando, defiende y guarda respuestas si la va perdiendo.
 */
final class EryStyles
{
    public const DEFAULT = 'equilibrada';

    /** Estilo de partida que cambia en cada decisión según la mesa (el de siempre desde ADR-1189). */
    public const SITUATIONAL = 'por_situacion';

    /** Con la carrera empatada y al menos estos turnos por delante, nadie apura: se guardan respuestas. */
    private const LONG_RACE_TURNS = 5;

    /**
     * Perillas por plan del mazo (`"plan"` de la lista, `EryDeckPlan`). Revisión del 28-11-2026: con
     * mazos de control, las personas que ganan responden 0,48 jugadas rivales por cada una (las que
     * pierden 0,29; Ery 0,24): guardar la respuesta con un Oro de sobra, quedarse también con la mesa
     * pareja y no cobrarle tanto a gastar una Única.
     *
     * @var array<string, array<string, mixed>>
     */
    public const PLAN_OVERRIDES = [
        'control' => ['answerSpareGold' => 1, 'waitsOnEvenBoard' => true, 'waitsEarly' => true, 'uniqueSurcharge' => 1.0],
    ];

    /** @return array<string, array<string, mixed>> clave => perillas que cambian respecto de `EryProfile::current()` */
    public static function all(): array
    {
        return [
            // La de siempre (laboratorio, ADR-1162).
            self::DEFAULT => [],
            // Presiona: arriesga Aliados al atacar y guarda menos defensores.
            'agresiva' => ['attackLossWeight' => 1.0, 'lowCastleKeepDefender' => 12, 'safeCastleWhenBlocking' => 6, 'drawGo' => false],
            // Contesta todo lo que pueda: guarda Oro y su Única pesa menos.
            'control' => ['maxHeldGold' => 1, 'uniqueSurcharge' => 1.0, 'attackLossWeight' => 2.5, 'lowCastleKeepDefender' => 22],
            // Guarda las respuestas para lo grande y sólo frena ataques fuertes en la Guerra.
            'paciente' => ['responseMargin' => 1.0, 'uniqueSurcharge' => 3.0, 'warThreat' => 4],
        ];
    }

    public static function exists(string $key): bool
    {
        return $key === self::SITUATIONAL || array_key_exists($key, self::all());
    }

    /** @param  array<string, mixed>  $extra  perillas encima del estilo (el laboratorio apaga algunas por asiento) */
    public static function profile(string $key, array $extra = []): EryProfile
    {
        $overrides = [...(self::all()[$key] ?? []), ...$extra];

        return $overrides === [] ? EryProfile::current() : new EryProfile(...[...get_object_vars(EryProfile::current()), ...$overrides]);
    }

    /**
     * Estilo para este momento según la carrera de daño: turnos que necesita cada lado para
     * vaciar el Castillo del otro con la Fuerza que tiene en juego.
     *
     * - La va perdiendo (o el rival presiona y Ery no): `control`, deja defensores y guarda
     *   Oro para responder; es la remontada.
     * - La va ganando (o sólo Ery presiona): `agresiva`.
     * - Empatada y larga: `paciente`, guarda las respuestas para lo grande.
     * - Empatada y corta, o mesa vacía: `equilibrada`.
     *
     * @param  array{own_castle?:int, rival_castle?:int, own_strength?:int, rival_strength?:int}  $race
     */
    public static function situational(array $race): string
    {
        $own = self::turnsToWin((int) ($race['rival_castle'] ?? 0), (int) ($race['own_strength'] ?? 0));
        $rival = self::turnsToWin((int) ($race['own_castle'] ?? 0), (int) ($race['rival_strength'] ?? 0));

        return match (true) {
            $own === null && $rival === null => self::DEFAULT,
            $rival !== null && ($own === null || $rival < $own) => 'control',
            $own !== null && ($rival === null || $own < $rival) => 'agresiva',
            $own >= self::LONG_RACE_TURNS => 'paciente',
            default => self::DEFAULT,
        };
    }

    /** Media de la Beta: la tasa de victorias estimada (con una victoria y una derrota de partida). */
    public static function estimatedWinRate(int $plays, int $wins): float
    {
        return (1 + max(0, $wins)) / (2 + max(0, $plays));
    }

    /** Turnos para vaciar `$castle` con `$strength` por turno; null si no hay Fuerza en juego. */
    private static function turnsToWin(int $castle, int $strength): ?int
    {
        return $strength > 0 ? (int) ceil(max(0, $castle) / $strength) : null;
    }
}
