<?php

namespace App\Domain\Game\Rules;

final class ImperioAttackEligibility
{
    public function __construct(

        private readonly ImperioRuntimeRules $runtime,
    ) {}

    /**
     * @param  array<string, mixed>  $card
     * @param  array<string, mixed>  $state
     * @return array{eligible:bool,reason:?string,uses_furia:bool}
     */
    public function evaluate(array $card, array $state): array
    {
        if (($state['phase_code'] ?? null) !== 'batalla_mitologica'
            || ($state['step_code'] ?? null) !== 'declaracion_ataque') {
            return $this->denied('No estás en el Paso de Declaración de Ataque.');
        }
        if (($card['zone'] ?? null) !== 'defense_line') {
            return $this->denied('El Aliado no está en la Línea de Defensa.');
        }
        if (! str_contains($this->normalize((string) ($card['card_type'] ?? '')), 'aliado')) {
            return $this->denied('La carta no es un Aliado.');
        }

        $controllerId = (string) ($card['controller_player_id'] ?? '');
        if ($controllerId !== (string) ($state['active_player_id'] ?? '')) {
            return $this->denied('El Aliado no es controlado por el jugador activo.');
        }
        if ((array) ($state['action_stack'] ?? []) !== []
            || (($state['response_window']['status'] ?? null) === 'open')
            || (array) ($state['mandatory_windows'] ?? []) !== []) {
            return $this->denied('Hay una ventana pendiente antes de declarar atacantes.');
        }

        $instanceId = (string) ($card['instance_id'] ?? '');
        // Príncipe Alfred (`PUEDE_ATACAR`, Eder 2026-10-02): el permiso de una
        // habilidad se superpone a cualquier restricción de CARTA que diga que
        // el Aliado no puede atacar, incluida su entrada este turno
        // (confirmado por Eder, 2026-10-19).
        $mayAttackDespiteRestrictions = $instanceId !== ''
            && $this->hasTemporaryRestriction($state, $instanceId, 'allow_attack');
        if (! $mayAttackDespiteRestrictions && $instanceId !== ''
            && $this->hasTemporaryRestriction($state, $instanceId, 'cannot_attack')) {
            return $this->denied('Un efecto impide que este Aliado ataque.');
        }
        // Regalo Inesperado (ADR-154): Habilidad Continua mientras el Aliado
        // porte el Arma, no un `temporary_effects` puntual como el chequeo de
        // arriba -ver `MatchAttackService::eligibilityPayload()`-.
        if (! $mayAttackDespiteRestrictions && (bool) ($card['bearer_cannot_attack'] ?? false)) {
            return $this->denied('El portador de un Arma equipada no puede ser declarado atacante mientras la porte.');
        }
        // Flamel el Alquimista ("Guardián"): mismo criterio que el chequeo de
        // arriba, pero por una característica propia del Aliado, sin ningún
        // Arma equipada de por medio (ver `ImperioContinuousEffectService::
        // selfCannotAttack()`).
        if (! $mayAttackDespiteRestrictions && (bool) ($card['self_cannot_attack'] ?? false)) {
            return $this->denied('El Aliado tiene Guardián: no puede ser declarado atacante.');
        }
        // Helesponto y Olimpo: restricción de carta sobre ciertos Aliados de ambos bandos.
        if (! $mayAttackDespiteRestrictions && ($card['attack_lock_reason'] ?? null) !== null) {
            return $this->denied($card['attack_lock_reason']);
        }

        $currentTurn = (int) ($state['turn_number'] ?? 1);
        $enteredTurn = isset($card['entered_play_turn']) ? (int) $card['entered_play_turn'] : null;
        $enteredControllerId = isset($card['entered_play_controller_id'])
            ? (string) $card['entered_play_controller_id']
            : null;
        $remainedControlledSinceGrouping = $enteredTurn !== null
            && $enteredTurn < $currentTurn
            && $enteredControllerId === $controllerId;
        if ($remainedControlledSinceGrouping || $mayAttackDespiteRestrictions) {
            return ['eligible' => true, 'reason' => null, 'uses_furia' => false];
        }

        $hasFuria = (false
            && ! in_array('furia', array_map('mb_strtolower', (array) ($card['lost_keywords'] ?? [])), true))
            || in_array('furia', array_map('mb_strtolower', (array) ($card['granted_keywords'] ?? [])), true);
        $suppressed = array_key_exists('abilities_suppressed', $card)
            ? (bool) $card['abilities_suppressed']
            : ($instanceId !== '' && $this->runtime->isAbilitySuppressed($state, $instanceId));
        // `granted_keywords` ya excluye la Furia propia de un Aliado sin
        // habilidades (`scope: self`); la que concede otra carta sigue (ADR-2423).
        if ($hasFuria) {
            return ['eligible' => true, 'reason' => null, 'uses_furia' => true];
        }
        // Yasuke: "Puede atacar el turno que entra en juego" sin tener Furia
        // (`ImperioContinuousEffectService::mayAttackOnEntryTurn()`, ya filtra la supresión).
        if ((bool) ($card['may_attack_entry_turn'] ?? false)) {
            return ['eligible' => true, 'reason' => null, 'uses_furia' => false];
        }

        return $this->denied(
            $suppressed
                ? 'El Aliado perdió sus habilidades y no tiene Furia por otra carta.'
                : 'El Aliado no permaneció bajo tu control desde la última Agrupación y no tiene Furia.',
        );
    }

    /** @return array{eligible:false,reason:string,uses_furia:false} */
    private function denied(string $reason): array
    {
        return ['eligible' => false, 'reason' => $reason, 'uses_furia' => false];
    }

    private function normalize(string $value): string
    {
        return str_replace(
            ['á', 'é', 'í', 'ó', 'ú', 'ü'],
            ['a', 'e', 'i', 'o', 'u', 'u'],
            mb_strtolower(trim($value)),
        );
    }

    /** @param array<string, mixed> $state */
    private function hasTemporaryRestriction(array $state, string $instanceId, string $kind): bool
    {
        return collect((array) ($state['temporary_effects'] ?? []))->contains(
            fn (array $effect): bool => ($effect['kind'] ?? null) === $kind
                && (string) ($effect['target_instance_id'] ?? '') === $instanceId,
        );
    }
}
