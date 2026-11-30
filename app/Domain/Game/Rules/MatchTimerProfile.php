<?php

namespace App\Domain\Game\Rules;

/**
 * Plazos propios de una partida (ADR-2461). Un torneo puede fijar plazos más cortos para
 * responder, pasar y declarar (AMS - Arena FX Online, Eder 27-11-2026). Se copian al estado
 * al preparar la partida y no cambian durante ella; sin perfil rigen los plazos generales.
 *
 * Sólo cubre ventanas que se abren con el estado a mano. Las búsquedas en el Castillo y las
 * elecciones de una habilidad conservan su plazo general.
 */
final class MatchTimerProfile
{
    public const KEY = 'timer_profile';

    /**
     * Marca de las partidas con plazos escalados (ADR-2500). Se fija al preparar la partida: las
     * partidas ya en curso al publicar el cambio conservan los plazos fijos de antes.
     */
    public const SCALING_KEY = 'timer_scaling';

    /**
     * Plazos escalados (Eder, 29-11-2026; medidos sobre 200.000 acciones de personas en Railway):
     * [base, segundos por unidad, tope]. La unidad depende de la ventana: cartas mostradas,
     * opciones, cartas en la cadena, Aliados que pueden atacar, atacantes, habilidades a ordenar,
     * o cartas a descartar.
     */
    public const SCALED = [
        'castle_search_seconds' => [20, 2, 90],
        'trigger_choice_seconds' => [15, 3, 60],
        'response_seconds' => [20, 10, 60],
        'attack_declaration_seconds' => [20, 3, 45],
        'block_declaration_seconds' => [20, 3, 45],
        'attack_trigger_order_seconds' => [10, 5, 40],
        'hand_limit_discard_seconds' => [20, 5, 45],
        // La Vigilia ya se reinicia completa tras cada carta jugada o habilidad activada
        // (`ActionLifecycle::refreshTimedPhaseOpportunity`): 60 s por tramo, sin acumular.
        'vigil_action_seconds' => [60, 0, 60],
        'grouping_phase_action_seconds' => [15, 0, 15],
        'final_phase_action_seconds' => [15, 0, 15],
    ];

    /** Claves admitidas y su rango permitido en segundos (las *_cap_ms van en milisegundos). */
    public const LIMITS = [
        'response_seconds' => [10, 120],
        'combat_priority_seconds' => [10, 120],
        'attack_declaration_seconds' => [10, 120],
        'block_declaration_seconds' => [10, 120],
        'vigil_closing_seconds' => [10, 120],
        'grouping_phase_action_seconds' => [10, 120],
        'final_phase_action_seconds' => [10, 120],
        'priority_interaction_cap_ms' => [10000, 120000],
        'priority_lease_cap_ms' => [10000, 300000],
    ];

    /**
     * Normaliza un perfil: descarta claves desconocidas y lo que quede fuera de rango.
     *
     * @param  array<string, mixed>|null  $profile
     * @return array<string, int>
     */
    public static function normalize(?array $profile): array
    {
        $clean = [];
        foreach ((array) $profile as $key => $value) {
            if (! isset(self::LIMITS[$key]) || ! is_numeric($value)) {
                continue;
            }
            [$min, $max] = self::LIMITS[$key];
            $value = (int) $value;
            if ($value >= $min && $value <= $max) {
                $clean[$key] = $value;
            }
        }

        return $clean;
    }

    /**
     * El plazo de la partida para $key, o $default si su perfil no lo fija.
     *
     * @param  array<string, mixed>  $state
     */
    public static function seconds(array $state, string $key, int $default): int
    {
        return max(1, (int) ($state[self::KEY][$key] ?? $default));
    }

    /**
     * Plazo escalado de $key para $units unidades. Un perfil de torneo fija el valor (no escala) y
     * una partida sin la marca de escalado usa $default, el plazo fijo de antes.
     *
     * @param  array<string, mixed>  $state
     */
    public static function scaled(array $state, string $key, int $default, int $units): int
    {
        if (isset($state[self::KEY][$key])) {
            return max(1, (int) $state[self::KEY][$key]);
        }
        if (empty($state[self::SCALING_KEY]) || ! isset(self::SCALED[$key])) {
            return max(1, $default);
        }
        [$base, $perUnit, $cap] = self::SCALED[$key];

        return max(1, min($cap, $base + $perUnit * max(0, $units)));
    }

    /**
     * Búsquedas y miradas en el Castillo (ADR-2500): unas cien rutas abren la elección con el plazo
     * fijo (`CastleSearchTimer::deadline()`). Al guardar el estado se reemplaza ese plazo por el
     * escalado según las cartas mostradas. Sólo se toca un plazo recién abierto con el valor fijo
     * (no los plazos propios de una habilidad) y una sola vez (`scaled_deadline`).
     *
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    public static function scaleCastleSearch(array $state, int $legacySeconds, int $nowTimestamp, ?callable $shownCards = null): array
    {
        $key = CatalogCastleSearchChoice::KEY;
        $choice = $state[$key] ?? null;
        if (! is_array($choice) || ! is_string($choice['deadline'] ?? null) || $choice['deadline'] === '') {
            return $state;
        }
        if (($choice['scaled_deadline'] ?? null) === $choice['deadline']
            || empty($state[self::SCALING_KEY]) || isset($state[self::KEY]['castle_search_seconds'])) {
            return $state;
        }
        $deadline = strtotime($choice['deadline']);
        if ($deadline === false || abs($deadline - ($nowTimestamp + $legacySeconds)) > 3) {
            return $state;
        }
        $shown = max(
            count((array) ($choice['candidate_instance_ids'] ?? [])),
            count((array) ($choice['revealed_instance_ids'] ?? [])),
        );
        // Las cartas que muestra el diálogo (`CastleSearchShownCards`): en una búsqueda en el Castillo
        // completo (Katana) la elección no lista las cartas y sin esto contaba 0: 20 s (MCH-ANJ9P8F,
        // 29-11-2026). Recibe el estado completo; null = la elección no muestra Castillo/Cementerio.
        if ($shownCards !== null) {
            $shown = max($shown, (int) ($shownCards($state) ?? 0));
        }
        $iso = gmdate('Y-m-d\TH:i:s\+00:00', $nowTimestamp + self::scaled($state, 'castle_search_seconds', $legacySeconds, $shown));
        $state[$key]['deadline'] = $iso;
        $state[$key]['scaled_deadline'] = $iso;

        return $state;
    }
}
