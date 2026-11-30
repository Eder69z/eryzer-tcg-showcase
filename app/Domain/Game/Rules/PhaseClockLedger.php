<?php

namespace App\Domain\Game\Rules;

/**
 * Libro de pausas del reloj de la fase en curso (Agrupación, Vigilia, cierre
 * de Vigilia, Final, declaración de ataque). Puro: sólo aritmética sobre un
 * arreglo y milisegundos, sin base de datos ni reloj propio -`PhaseClockService`
 * lo persiste fuera de `state_json`-.
 *
 * Dos orígenes de pausa, ambos suman "tiempo extra" al plazo original en vez
 * de editar la ventana (el plazo crudo y su firma no cambian, así que nada del
 * estado hasheado se toca):
 *  - Retención del servidor (`hold_since_ms`): una elección de efecto o una
 *    búsqueda en Castillo está pendiente -la carta se está resolviendo-.
 *    Sin tope: la partida ni siquiera puede avanzar mientras dura.
 *  - Arriendo del cliente (`lease_*`): quien sostiene el reloj tiene abierto
 *    un diálogo para declarar una jugada, activación o respuesta (todavía no
 *    existe nada en el servidor). Es un sub-temporizador SOBRE el reloj
 *    congelado: cada interacción (diálogo abierto hasta cerrarse) tiene su
 *    propio tope `INTERACTION_CAP_MS`, que se reinicia al cerrar el diálogo, y
 *    al agotarse el reloj original reanuda con el tiempo que le quedaba. Un tope
 *    total por ventana (`LEASE_CAP_MS`) evita encadenar interacciones sin fin.
 *
 * Forma del libro: `sig`, `extra_ms`, `hold_since_ms`, `lease_since_ms`,
 * `lease_until_ms`, `lease_used_ms`, `interaction_used_ms`.
 */
final class PhaseClockLedger
{
    /** Cuánto dura un arriendo sin renovarse (el cliente lo renueva cada 5 s). */
    public const LEASE_HORIZON_MS = 12000;

    /** Tope de una interacción (un diálogo abierto): se reinicia al cerrarlo. */
    public const INTERACTION_CAP_MS = 60000;

    /** Tope de tiempo total que las interacciones pueden retener una misma ventana. */
    public const LEASE_CAP_MS = 180000;

    /**
     * Cadena de respuestas y prioridad de Guerra de Talismanes: el rival espera
     * la decisión, así que los topes son más cortos (Eder 07-11-2026, Bushido
     * en MCH-Z3D9PAV): 30 s por diálogo y 60 s en total por ventana.
     */
    public const PRIORITY_INTERACTION_CAP_MS = 30000;

    public const PRIORITY_LEASE_CAP_MS = 60000;

    /** Ventanas de prioridad (prefijo de la firma de `TimedPhaseWindows::signature()`). */
    private const PRIORITY_WINDOWS = ['response_window', 'combat_priority_window', Imperio\PlayMoments::WINDOW_KEY];

    /** @return array<string, mixed> */
    public static function blank(?string $signature): array
    {
        return [
            'sig' => $signature,
            'extra_ms' => 0,
            'hold_since_ms' => null,
            'lease_since_ms' => null,
            'lease_until_ms' => null,
            'lease_used_ms' => 0,
            'interaction_used_ms' => 0,
        ];
    }

    /**
     * El libro sólo vale para la apertura de ventana que lo creó.
     *
     * Con $state, los topes de prioridad salen del perfil de plazos de la partida
     * (`MatchTimerProfile`, ADR-2461); sin perfil rigen las constantes.
     *
     * @param  array<string, mixed>|null  $ledger
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    public static function forSignature(?array $ledger, ?string $signature, array $state = []): array
    {
        $ledger = ! is_array($ledger) || ($ledger['sig'] ?? null) !== $signature
            ? self::blank($signature)
            : array_replace(self::blank($signature), $ledger);
        foreach (['priority_interaction_cap_ms', 'priority_lease_cap_ms'] as $cap) {
            if (isset($state[MatchTimerProfile::KEY][$cap])) {
                $ledger[$cap] = (int) $state[MatchTimerProfile::KEY][$cap];
            }
        }

        return $ledger;
    }

    /**
     * Milisegundos que el plazo original debe correrse a $nowMs.
     *
     * @param  array<string, mixed>  $ledger
     */
    public static function extraMs(array $ledger, int $nowMs): int
    {
        $extra = (int) ($ledger['extra_ms'] ?? 0);
        if (($ledger['hold_since_ms'] ?? null) !== null) {
            $extra += max(0, $nowMs - (int) $ledger['hold_since_ms']);
        }

        return $extra + self::runningLeaseMs($ledger, $nowMs);
    }

    /** @param array<string, mixed> $ledger */
    public static function isHeld(array $ledger, int $nowMs): bool
    {
        if (($ledger['hold_since_ms'] ?? null) !== null) {
            return true;
        }
        if (($ledger['lease_since_ms'] ?? null) === null) {
            return false;
        }

        return $nowMs <= (int) ($ledger['lease_until_ms'] ?? 0)
            && self::leaseBudgetMs($ledger, self::runningLeaseMs($ledger, $nowMs, false)) > 0;
    }

    /**
     * Milisegundos que le quedan al sub-temporizador de la interacción en curso
     * (0 si no hay arriendo vigente): lo que el cliente muestra como cuenta
     * regresiva de su acción.
     *
     * @param  array<string, mixed>  $ledger
     */
    public static function leaseRemainingMs(array $ledger, int $nowMs): int
    {
        if (! self::isHeld($ledger, $nowMs) || ($ledger['hold_since_ms'] ?? null) !== null) {
            return 0;
        }

        return self::leaseBudgetMs($ledger, self::runningLeaseMs($ledger, $nowMs, false));
    }

    /**
     * Transición: hay (o ya no hay) una elección pendiente en el servidor.
     *
     * @param  array<string, mixed>  $ledger
     * @return array<string, mixed>
     */
    public static function observeHold(array $ledger, bool $held, int $nowMs): array
    {
        $holding = ($ledger['hold_since_ms'] ?? null) !== null;
        if ($held && ! $holding) {
            // La retención del servidor ya detiene el reloj: un arriendo del
            // cliente en curso se cierra para no contar el mismo tiempo dos veces.
            $ledger = self::closeLease($ledger, $nowMs);
            $ledger['hold_since_ms'] = $nowMs;
        } elseif (! $held && $holding) {
            $ledger['extra_ms'] = (int) $ledger['extra_ms'] + max(0, $nowMs - (int) $ledger['hold_since_ms']);
            $ledger['hold_since_ms'] = null;
        }

        return $ledger;
    }

    /**
     * Transición: el jugador activo abre/mantiene (`true`) o cierra (`false`) un
     * diálogo de declaración. Devuelve `null` si no corresponde cambiar nada
     * (retención del servidor ya activa, o tope de arriendo agotado).
     *
     * @param  array<string, mixed>  $ledger
     * @return array<string, mixed>|null
     */
    public static function observeLease(array $ledger, bool $held, int $nowMs): ?array
    {
        if (! $held) {
            // Cerrar el diálogo termina la interacción: la siguiente arranca
            // con su sub-temporizador completo.
            $ledger = self::closeLease($ledger, $nowMs);
            $ledger['interaction_used_ms'] = 0;

            return $ledger;
        }
        if (($ledger['hold_since_ms'] ?? null) !== null) {
            return null;
        }
        if (self::leaseBudgetMs($ledger, self::runningLeaseMs($ledger, $nowMs, false)) <= 0) {
            return self::closeLease($ledger, $nowMs);
        }

        $lapsed = ($ledger['lease_since_ms'] ?? null) !== null && $nowMs > (int) $ledger['lease_until_ms'];
        if ($lapsed) {
            $ledger = self::closeLease($ledger, $nowMs);
        }
        if (($ledger['lease_since_ms'] ?? null) === null) {
            $ledger['lease_since_ms'] = $nowMs;
        }
        $ledger['lease_until_ms'] = $nowMs + self::LEASE_HORIZON_MS;

        return $ledger;
    }

    /**
     * Suma el arriendo en curso (recortado a su vencimiento y al tope) a lo
     * acumulado y lo deja cerrado.
     *
     * @param  array<string, mixed>  $ledger
     * @return array<string, mixed>
     */
    public static function closeLease(array $ledger, int $nowMs): array
    {
        $running = self::runningLeaseMs($ledger, $nowMs);
        $ledger['extra_ms'] = (int) $ledger['extra_ms'] + $running;
        $ledger['lease_used_ms'] = (int) $ledger['lease_used_ms'] + $running;
        $ledger['interaction_used_ms'] = (int) ($ledger['interaction_used_ms'] ?? 0) + $running;
        $ledger['lease_since_ms'] = null;
        $ledger['lease_until_ms'] = null;

        return $ledger;
    }

    /**
     * Tiempo del arriendo abierto: desde que empezó hasta ahora o su
     * vencimiento (lo que ocurra primero), sin pasar el tope total.
     *
     * @param  array<string, mixed>  $ledger
     */
    private static function runningLeaseMs(array $ledger, int $nowMs, bool $capped = true): int
    {
        if (($ledger['lease_since_ms'] ?? null) === null) {
            return 0;
        }
        $until = min($nowMs, (int) ($ledger['lease_until_ms'] ?? $nowMs));
        $running = max(0, $until - (int) $ledger['lease_since_ms']);
        if (! $capped) {
            return $running;
        }

        return min($running, max(0, self::leaseBudgetMs($ledger, 0)));
    }

    /**
     * Lo que le queda al arriendo: el menor entre lo que resta de la
     * interacción y lo que resta de la ventana, descontando $runningMs.
     *
     * @param  array<string, mixed>  $ledger
     */
    private static function leaseBudgetMs(array $ledger, int $runningMs): int
    {
        $priority = in_array(strtok((string) ($ledger['sig'] ?? ''), '|'), self::PRIORITY_WINDOWS, true);

        return min(
            ($priority ? (int) ($ledger['priority_interaction_cap_ms'] ?? self::PRIORITY_INTERACTION_CAP_MS) : self::INTERACTION_CAP_MS) - (int) ($ledger['interaction_used_ms'] ?? 0),
            ($priority ? (int) ($ledger['priority_lease_cap_ms'] ?? self::PRIORITY_LEASE_CAP_MS) : self::LEASE_CAP_MS) - (int) ($ledger['lease_used_ms'] ?? 0),
        ) - $runningMs;
    }
}
