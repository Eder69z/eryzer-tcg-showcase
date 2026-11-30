<?php

namespace App\Domain\Game\Rules;

/**
 * Las ventanas con temporizador propio de la fase en curso (`grouping_phase_window`,
 * `vigil_action_window`, `final_phase_window`...). Un solo lugar decide cuál
 * corresponde a un estado, para que `ActionLifecycle` (suspender/reabrir al
 * abrir y cerrar una cadena de respuestas) y `PhaseClockLedger` (pausas por
 * elecciones pendientes) no puedan discrepar.
 */
final class TimedPhaseWindows
{
    /** @param array<string, mixed> $state */
    public static function key(array $state): ?string
    {
        // Momento de juego de Imperio (ADR-2188): manda sobre la ventana de la fase mientras
        // está abierta, así una cadena la suspende y la reabre como a las demás.
        if (is_array($state[Imperio\PlayMoments::WINDOW_KEY] ?? null)) {
            return Imperio\PlayMoments::WINDOW_KEY;
        }

        return match ($state['phase_code'] ?? null) {
            'agrupacion' => 'grouping_phase_window',
            // Mercaderes: dentro del cierre de Vigilia dedicado
            // (`step_code === 'cierre'`, ver `MatchTurnService::
            // enterVigilClosing()`), la ventana con temporizador propia es
            // `vigil_closing_window`, no `vigil_action_window` -ya cerrada al
            // entrar a ese cierre-.
            'vigilia' => ($state['step_code'] ?? 'main') === 'cierre' ? 'vigil_closing_window' : 'vigil_action_window',
            'final' => 'final_phase_window',
            'batalla_mitologica' => match ($state['step_code'] ?? null) {
                'declaracion_ataque' => 'attack_declaration_window',
                'declaracion_bloqueo' => 'block_declaration_window',
                default => null,
            },
            default => null,
        };
    }

    /**
     * Ventana de la fase en curso que sólo el jugador activo consume al
     * declarar acciones (todas menos la declaración de bloqueos, que decide el
     * defensor con su propio reloj).
     *
     * @param  array<string, mixed>  $state
     */
    public static function activePlayerKey(array $state): ?string
    {
        $key = self::key($state);

        return $key === 'block_declaration_window' ? null : $key;
    }

    /**
     * Ventana cuyo plazo corre AHORA y que el reloj puede retener: una cadena
     * de respuestas o la prioridad de Guerra de Talismanes abiertas mandan
     * sobre la ventana de fase (que queda suspendida debajo de ellas).
     *
     * @param  array<string, mixed>  $state
     */
    public static function clockKey(array $state): ?string
    {
        if (is_array($state['response_window'] ?? null)
            && ($state['response_window']['status'] ?? null) === 'open') {
            return 'response_window';
        }
        if (($state['step_code'] ?? null) === 'guerra_talismanes'
            && is_array($state['combat_priority_window'] ?? null)
            && ($state['combat_priority_window']['status'] ?? null) === 'open') {
            return 'combat_priority_window';
        }

        return self::activePlayerKey($state);
    }

    /**
     * Jugador que decide dentro de la ventana del reloj (el único que puede
     * retenerlo): quien tiene la prioridad en respuestas/Guerra de Talismanes,
     * o el jugador activo en las ventanas de fase.
     *
     * @param  array<string, mixed>  $state
     */
    public static function clockHolderId(array $state, string $key): string
    {
        return (string) match ($key) {
            'response_window', 'combat_priority_window' => $state[$key]['holder_player_id'] ?? '',
            Imperio\PlayMoments::WINDOW_KEY => Imperio\PlayMoments::holder((array) $state[$key]) ?? '',
            default => self::passedToId($state, $key) ?? $state['active_player_id'] ?? '',
        };
    }

    /**
     * Pase mutuo (Agrupación, final de la Vigilia, Fase Final): tras el pase del activo decide
     * el rival, que tiene la prioridad mientras ese pase siga vigente.
     *
     * @param  array<string, mixed>  $state
     */
    private static function passedToId(array $state, string $key): ?string
    {
        $window = $state[$key] ?? null;
        if (! is_array($window) || (int) ($window['last_pass_player_id'] ?? 0) <= 0
            || (int) ($window['last_pass_version'] ?? -1) !== (int) ($state['state_version'] ?? 0)) {
            return null;
        }
        $priority = (string) ($state['priority_player_id'] ?? '');

        return $priority !== '' && $priority !== (string) $window['last_pass_player_id'] ? $priority : null;
    }

    /**
     * Identifica UNA apertura concreta de la ventana: si se reabre (otro
     * `opened_at`/`deadline`), es otra firma y su libro de pausas empieza de cero.
     *
     * @param  array<string, mixed>  $state
     */
    public static function signature(array $state, ?string $key = null): ?string
    {
        $key ??= self::clockKey($state);
        if ($key === null || ! is_array($state[$key] ?? null)) {
            return null;
        }
        $deadline = $state[$key]['deadline'] ?? null;
        if (! is_string($deadline) || $deadline === '') {
            return null;
        }

        return $key.'|'.($state[$key]['opened_at'] ?? '').'|'.$deadline;
    }
}
