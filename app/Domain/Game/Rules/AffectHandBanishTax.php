<?php

namespace App\Domain\Game\Rules;

/**
 * Fisión Nuclear IMP (ADR-2479): «hasta tu próximo turno, para afectar tus cartas en juego tu oponente
 * debe Desterrar una carta de su mano». Es un coste adicional del rival: una carta de su mano por cada
 * efecto que vaya a afectar tus cartas, sean una o todas, con o sin Objetivo (FAQ Titanes, Fisión
 * Nuclear, p. 3). Las habilidades continuas no lo pagan (FAQ Espíritu Samurái, Sake, p. 8).
 *
 * Sólo estado (sin Eloquent). El efecto temporal va en `temporary_effects` con `kind` = KIND y
 * `player_id` del protegido. El pago queda en `PAID_KEY`: `{payer_player_id, for_player_id,
 * stack_id}`. Se paga antes de declarar la acción (`stack_id` nulo) y `ActionLifecycle` lo liga al
 * primer elemento que ese jugador pone en la pila. Mientras no haya pago, las cartas en juego del
 * protegido cuentan como «no pueden ser afectadas por efectos oponentes» para ese rival
 * (`ImperioContinuousEffectService::isShieldedFromOpponentEffects`).
 */
final class AffectHandBanishTax
{
    public const KIND = 'affect_cards_hand_banish_tax';

    public const PAID_KEY = 'affect_hand_banish_tax_paid';

    /** Elemento de la pila que se está resolviendo (lo deja `MatchStackResolver`, sólo en memoria). */
    public const RESOLVING_KEY = '_affect_tax_resolving_stack_id';

    /** @param  array<string, mixed>  $state */
    public static function isActive(array $state, string $protectedPlayerId): bool
    {
        $turn = (int) ($state['turn_number'] ?? 1);
        foreach ((array) ($state['temporary_effects'] ?? []) as $effect) {
            if (is_array($effect)
                && ($effect['kind'] ?? null) === self::KIND
                && (string) ($effect['player_id'] ?? '') === $protectedPlayerId
                && (! isset($effect['expires_turn']) || $turn < (int) $effect['expires_turn'])) {
                return true;
            }
        }

        return false;
    }

    /**
     * ¿Las cartas en juego de `$protectedPlayerId` quedan fuera del alcance de un efecto de `$actorPlayerId`?
     *
     * @param  array<string, mixed>  $state
     */
    public static function shields(array $state, string $protectedPlayerId, string $actorPlayerId): bool
    {
        return $actorPlayerId !== '' && $actorPlayerId !== $protectedPlayerId
            && self::isActive($state, $protectedPlayerId)
            && ! self::waived($state, $actorPlayerId, $protectedPlayerId);
    }

    /**
     * Pago vigente. Al resolver un elemento sólo cuenta el pago ligado a ese elemento; fuera de la
     * resolución (al declarar o al elegir) cuenta el pago pendiente o el de la acción en curso.
     *
     * @param  array<string, mixed>  $state
     */
    public static function waived(array $state, string $actorPlayerId, string $protectedPlayerId): bool
    {
        $resolving = isset($state[self::RESOLVING_KEY]) ? (string) $state[self::RESOLVING_KEY] : null;
        $turn = (int) ($state['turn_number'] ?? 1);
        foreach (self::payments($state) as $payment) {
            // Un pago sólo vale en el turno en que se hizo.
            if ((string) ($payment['payer_player_id'] ?? '') !== $actorPlayerId
                || (string) ($payment['for_player_id'] ?? '') !== $protectedPlayerId
                || (int) ($payment['turn'] ?? $turn) !== $turn) {
                continue;
            }
            if ($resolving === null || (string) ($payment['stack_id'] ?? '') === $resolving) {
                return true;
            }
        }

        return false;
    }

    /** ¿Ya pagó y todavía no declaró la acción? @param  array<string, mixed>  $state */
    public static function hasPending(array $state, string $actorPlayerId, string $protectedPlayerId): bool
    {
        foreach (self::payments($state) as $payment) {
            if ((string) ($payment['payer_player_id'] ?? '') === $actorPlayerId
                && (string) ($payment['for_player_id'] ?? '') === $protectedPlayerId
                && ($payment['stack_id'] ?? null) === null) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    public static function recordPayment(array $state, string $actorPlayerId, string $protectedPlayerId): array
    {
        $state[self::PAID_KEY] = [...self::payments($state), [
            'payer_player_id' => $actorPlayerId,
            'for_player_id' => $protectedPlayerId,
            'stack_id' => null,
            'turn' => (int) ($state['turn_number'] ?? 1),
        ]];

        return $state;
    }

    /**
     * Una acción nueva de su controlador entra a la pila: los pagos de sus acciones ya resueltas
     * caducan y el pendiente queda ligado a ésta.
     *
     * @param  array<string, mixed>  $state
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    public static function bind(array $state, array $item): array
    {
        if (self::payments($state) === []) {
            return $state;
        }
        $actor = (string) ($item['controller_player_id'] ?? '');
        $onStack = self::stackIds($state);
        $payments = [];
        foreach (self::payments($state) as $payment) {
            $mine = (string) ($payment['payer_player_id'] ?? '') === $actor;
            $bound = ($payment['stack_id'] ?? null) !== null;
            if ($mine && $bound && ! in_array((string) $payment['stack_id'], $onStack, true)) {
                continue;
            }
            if ($mine && ! $bound) {
                $payment['stack_id'] = (string) ($item['stack_id'] ?? '');
            }
            $payments[] = $payment;
        }
        $state[self::PAID_KEY] = $payments;

        return $state;
    }

    /**
     * Cadena cerrada: caducan los pagos de turnos anteriores. El ligado a una acción ya resuelta sigue
     * hasta la próxima acción de quien pagó (`bind`) o el fin del turno, porque la parte JSON de esa
     * acción (disparada `card_resolved`) se resuelve después de cerrar la cadena.
     *
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    public static function clearSettled(array $state): array
    {
        if (self::payments($state) === []) {
            return $state;
        }
        $turn = (int) ($state['turn_number'] ?? 1);
        $state[self::PAID_KEY] = array_values(array_filter(
            self::payments($state),
            fn (array $payment): bool => (int) ($payment['turn'] ?? $turn) === $turn,
        ));

        return $state;
    }

    /**
     * @param  array<string, mixed>  $state
     * @return list<array<string, mixed>>
     */
    private static function payments(array $state): array
    {
        return array_values(array_filter((array) ($state[self::PAID_KEY] ?? []), 'is_array'));
    }

    /**
     * @param  array<string, mixed>  $state
     * @return list<string>
     */
    private static function stackIds(array $state): array
    {
        return array_values(array_map(
            fn ($item): string => (string) (is_array($item) ? ($item['stack_id'] ?? '') : ''),
            (array) ($state['action_stack'] ?? []),
        ));
    }
}
