<?php

namespace App\Domain\Game\Rules;

use DomainException;

final class ActionLifecycle
{
    public const DEFAULT_RESPONSE_SECONDS = 40;

    private ResponseWindowPolicyRegistry $policies;

    private int $responseSeconds;

    private int $combatPrioritySeconds;

    public function __construct(
        ?ResponseWindowPolicyRegistry $policies = null,
        int $responseSeconds = self::DEFAULT_RESPONSE_SECONDS,
        int $combatPrioritySeconds = 30,
    ) {
        $this->policies = $policies ?? new ResponseWindowPolicyRegistry;
        $this->responseSeconds = max(1, $responseSeconds);
        $this->combatPrioritySeconds = max(1, $combatPrioritySeconds);
    }

    public const STAGE_A_DECLARE = 'A_DECLARE';

    public const STAGE_B_TARGETS_COSTS = 'B_TARGETS_COSTS';

    public const STAGE_C_PRE_RESPONSE = 'C_PRE_RESPONSE';

    public const STAGE_D_RESPONSES = 'D_RESPONSES';

    public const STAGE_E_RESOLVE = 'E_RESOLVE';

    /**
     * @param  array<string, mixed>  $state
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    public function open(
        array $state,
        array $item,
        string $responderPlayerId,
        ResponseWindowPolicy $policy,
    ): array {
        if (($state['response_window']['status'] ?? null) === 'open') {
            throw new DomainException('RESPONSE_WINDOW_ALREADY_OPEN');
        }

        $state = $this->suspendTimedPhaseOpportunity($state);

        $item = $this->normalizeItem($item);
        // Fisión Nuclear (ADR-2479): el pago hecho antes de declarar queda ligado a esta acción.
        $state = AffectHandBanishTax::bind($state, $item);
        $item['stage'] = self::STAGE_D_RESPONSES;
        $item['status'] = 'awaiting_responses';

        $combatWindow = (array) ($state['combat_priority_window'] ?? []);
        if (($state['step_code'] ?? null) === 'guerra_talismanes'
            && ($combatWindow['status'] ?? null) === 'open') {
            $state['combat_priority_window']['status'] = 'suspended';
            $state['combat_priority_window']['resume_holder_player_id'] = $responderPlayerId;
            $state['combat_priority_window']['consecutive_passes'] = 0;
            $state['combat_priority_window']['last_pass_player_id'] = null;
            $state['combat_priority_window']['suspended_by_stack_id'] = $item['stack_id'];
        }

        $state['action_stack'] = [$item];
        $state['response_window'] = [
            'status' => 'open',
            'holder_player_id' => $responderPlayerId,
            'consecutive_passes' => 0,
            'last_pass_player_id' => null,
            'opened_for_stack_id' => $item['stack_id'],
            'policy' => $policy->snapshot(),
            'deadline' => now()->addSeconds(MatchTimerProfile::scaled($state, 'response_seconds', $this->responseSeconds, count((array) ($state['action_stack'] ?? []))))->toIso8601String(),
        ];
        $state['priority_player_id'] = $responderPlayerId;

        return $state;
    }

    /**
     * Push a response on top of the current chain. The responder's opponent gets
     * the first opportunity to answer that new action.
     *
     * @param  array<string, mixed>  $state
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    public function respond(array $state, array $item, string $nextPlayerId): array
    {
        $this->assertOpen($state);

        $item = $this->normalizeItem($item);
        $state = AffectHandBanishTax::bind($state, $item);
        $item['stage'] = self::STAGE_D_RESPONSES;
        $item['status'] = 'awaiting_responses';

        $state['action_stack'][] = $item;
        $state['response_window']['holder_player_id'] = $nextPlayerId;
        $state['response_window']['consecutive_passes'] = 0;
        $state['response_window']['last_pass_player_id'] = null;
        $state['response_window']['opened_for_stack_id'] = $item['stack_id'];
        $state['response_window']['deadline'] = now()->addSeconds(MatchTimerProfile::scaled($state, 'response_seconds', $this->responseSeconds, count((array) ($state['action_stack'] ?? []))))->toIso8601String();
        $state['priority_player_id'] = $nextPlayerId;

        return $state;
    }

    /**
     * Una disparada de "cuando juegue una carta" (Hidra Despiadada) se resuelve
     * sola, antes que la carta jugada (DAR FX 6.1 pasos C-E, p.17-18); luego la
     * carta que queda en el tope recibe su propia ventana de respuestas (paso F).
     *
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    public function reopenForTop(array $state, string $holderPlayerId): array
    {
        $stack = array_values((array) ($state['action_stack'] ?? []));
        if ($stack === [] || ! is_array($state['response_window'] ?? null)) {
            throw new DomainException('RESPONSE_WINDOW_NOT_REOPENABLE');
        }

        $state['response_window']['status'] = 'open';
        $state['response_window']['holder_player_id'] = $holderPlayerId;
        $state['response_window']['consecutive_passes'] = 0;
        $state['response_window']['last_pass_player_id'] = null;
        $state['response_window']['opened_for_stack_id'] = $stack[array_key_last($stack)]['stack_id'] ?? null;
        $state['response_window']['deadline'] = now()->addSeconds(MatchTimerProfile::scaled($state, 'response_seconds', $this->responseSeconds, count((array) ($state['action_stack'] ?? []))))->toIso8601String();
        $state['priority_player_id'] = $holderPlayerId;

        return $state;
    }

    /**
     * @param  array<string, mixed>  $state
     * @return array{state:array<string,mixed>,decision:string}
     */
    public function pass(array $state, string $playerId, string $otherPlayerId): array
    {
        $this->assertOpen($state);

        if ((string) $state['response_window']['holder_player_id'] !== $playerId) {
            throw new DomainException('PRIORITY_NOT_HELD');
        }

        $passes = (int) ($state['response_window']['consecutive_passes'] ?? 0) + 1;
        $state['response_window']['consecutive_passes'] = $passes;
        $state['response_window']['last_pass_player_id'] = $playerId;

        $policy = $this->policies->restore((array) ($state['response_window']['policy'] ?? []));
        $passesToResolve = $policy->passesToResolve;

        if ($passes >= $passesToResolve) {
            $state['response_window']['status'] = 'resolving';
            $state['response_window']['holder_player_id'] = null;
            $state['priority_player_id'] = null;

            return ['state' => $state, 'decision' => 'resolve_chain'];
        }

        $state['response_window']['holder_player_id'] = $otherPlayerId;
        $state['priority_player_id'] = $otherPlayerId;

        return ['state' => $state, 'decision' => 'handoff'];
    }

    /**
     * @param  array<string, mixed>  $state
     * @return array{state:array<string,mixed>,item:array<string,mixed>|null}
     */
    public function pop(array $state): array
    {
        $stack = array_values((array) ($state['action_stack'] ?? []));
        $policy = $this->policies->restore((array) ($state['response_window']['policy'] ?? []));
        $item = match ($policy->resolutionOrder) {
            ResolutionOrder::LastInFirstOut => array_pop($stack),
            default => throw new DomainException('RESOLUTION_ORDER_NOT_IMPLEMENTED'),
        };
        $state['action_stack'] = $stack;

        return ['state' => $state, 'item' => is_array($item) ? $item : null];
    }

    /** @param array<string, mixed> $state */
    public function close(array $state, string $priorityPlayerId): array
    {
        $state['action_stack'] = [];
        $state['response_window'] = null;

        $state = $this->refreshTimedPhaseOpportunity($state);

        // La jugada concedida completa la resolución antes de devolver la prioridad
        // normal (Kitsune/Brahma también pueden resolver en el turno del rival).
        $grant = (array) ($state['granted_free_play'] ?? []);
        $grantHolder = (string) ($grant['player_id'] ?? '') !== ''
            && (int) ($grant['state_version'] ?? -1) === (int) ($state['state_version'] ?? 0) + 1
            ? (string) $grant['player_id']
            : null;

        if (($state['step_code'] ?? null) === 'guerra_talismanes'
            && data_get($state, 'combat_priority_window.status') === 'suspended') {
            $resumeHolder = (string) data_get($state, 'combat_priority_window.resume_holder_player_id', '');
            if ($resumeHolder === '') {
                throw new DomainException('TALISMAN_WAR_RESUME_HOLDER_MISSING');
            }
            // En la Guerra, la jugada concedida se ofrece reabriendo la ventana a
            // quien la recibió: si pasa, la Guerra sigue con su reloj normal.
            $resumeHolder = $grantHolder ?? $resumeHolder;
            $state['combat_priority_window']['status'] = 'open';
            $state['combat_priority_window']['holder_player_id'] = $resumeHolder;
            $state['combat_priority_window']['consecutive_passes'] = 0;
            $state['combat_priority_window']['last_pass_player_id'] = null;
            $state['combat_priority_window']['deadline'] = now()->addSeconds(MatchTimerProfile::seconds($state, 'combat_priority_seconds', $this->combatPrioritySeconds))->toIso8601String();
            unset(
                $state['combat_priority_window']['resume_holder_player_id'],
                $state['combat_priority_window']['suspended_by_stack_id'],
            );
            $state['priority_player_id'] = $resumeHolder;

            return $state;
        }

        if ($grantHolder !== null) {
            $state['priority_player_id'] = $grantHolder;

            return $state;
        }

        // Momento de juego de Imperio (ADR-2188): resuelta la carta jugada en la ventana, todos
        // vuelven a tener derecho y decide primero el jugador activo (`PlayMoments::afterPlay()`).
        if (Imperio\PlayMoments::windowOpen($state) && (array) ($state['mandatory_windows'] ?? []) === []) {
            return Imperio\PlayMoments::afterPlay($state);
        }

        $nextMandatory = array_values((array) ($state['mandatory_windows'] ?? []))[0] ?? null;
        if (is_array($nextMandatory) && isset($nextMandatory['controller_player_id'])) {
            $state['priority_player_id'] = (string) $nextMandatory['controller_player_id'];
            $state['step_code'] = 'turn_begin_triggers';
        } else {
            $state['priority_player_id'] = $state['vigil_closing_window']['resume_holder_player_id'] ?? $priorityPlayerId;
            unset($state['vigil_closing_window']['resume_holder_player_id']);
            if (($state['phase_code'] ?? null) === 'agrupacion'
                && ($state['step_code'] ?? null) === 'turn_begin_triggers') {
                $state['step_code'] = 'main';
            }
        }

        return $state;
    }

    /** @param array<string, mixed> $state */
    private function refreshTimedPhaseOpportunity(array $state): array
    {
        $windowKey = $this->timedPhaseWindowKey($state);
        if ($windowKey === null || ! is_array($state[$windowKey] ?? null)) {
            return $state;
        }

        $state[$windowKey]['status'] = 'open';
        $state[$windowKey]['opened_at'] = now()->toIso8601String();
        $seconds = max(1, (int) ($state[$windowKey]['duration_seconds'] ?? $this->responseSeconds));
        $state[$windowKey]['deadline'] = now()->addSeconds($seconds)->toIso8601String();

        return $state;
    }

    /** @param array<string, mixed> $state */
    private function suspendTimedPhaseOpportunity(array $state): array
    {
        $windowKey = $this->timedPhaseWindowKey($state);
        if ($windowKey !== null && is_array($state[$windowKey] ?? null)) {
            if ($windowKey === 'vigil_closing_window') {
                $state[$windowKey]['resume_holder_player_id'] = $state['priority_player_id'] ?? $state['active_player_id'] ?? null;
            }
            $state[$windowKey]['status'] = 'suspended';
        }

        return $state;
    }

    /** @param array<string, mixed> $state */
    private function timedPhaseWindowKey(array $state): ?string
    {
        return TimedPhaseWindows::key($state);
    }

    /** @param array<string, mixed> $state */
    public function isOpen(array $state): bool
    {
        return ($state['response_window']['status'] ?? null) === 'open'
            && (array) ($state['action_stack'] ?? []) !== [];
    }

    /** @param array<string, mixed> $state */
    private function assertOpen(array $state): void
    {
        if (! $this->isOpen($state)) {
            throw new DomainException('RESPONSE_WINDOW_NOT_OPEN');
        }
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    private function normalizeItem(array $item): array
    {
        foreach (['stack_id', 'kind', 'controller_player_id', 'source_instance_id', 'source_zone'] as $required) {
            if (! isset($item[$required]) || $item[$required] === '') {
                throw new DomainException('INVALID_STACK_ITEM:'.$required);
            }
        }

        return array_merge([
            'stage' => self::STAGE_A_DECLARE,
            'status' => 'declared',
            'targets' => [],
            'costs' => [],
            'annulled' => false,
            'cancelled' => false,
            'public_label' => 'Acción en proceso',
        ], $item);
    }
}
