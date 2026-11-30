<?php

namespace App\Domain\Game\Rules;

use App\Domain\Game\Data\TriggerInstance;
use App\Domain\Game\Data\TriggerOrderingPlan;
use App\Domain\Game\Enums\CanonicalEventType;
use DomainException;

final class SimultaneousTriggerOrdering
{
    /**
     * Quién resuelve primero sus disparadas. Regla general (DAR FX agosto-2025, 4.8 p.16): el
     * jugador activo. Al JUGAR una carta manda su procedimiento (6.1 pasos C-E, p.18): primero
     * las disparadas de quien la jugó y después las del oponente. Sólo cambia algo cuando la
     * juega el jugador no activo (una respuesta) y todas las disparadas nacen de esa jugada
     * o del pago de sus costes (4.7 pasos C-E, p.15).
     *
     * @param  list<TriggerInstance>  $triggers
     * @return array{0:string,1:string} [primero, segundo]
     */
    public static function order(array $triggers, string $activePlayerId, string $inactivePlayerId): array
    {
        $players = [];
        foreach ($triggers as $trigger) {
            // Pago de costes (4.7 pasos C-E, p.15): primero el controlador de la habilidad.
            $payer = (string) ($trigger->triggeringEvent->publicPayload['cost_paid_by_player_id'] ?? '');
            if ($payer !== '') {
                $players[$payer] = true;

                continue;
            }
            if ($trigger->triggeringEvent->type !== CanonicalEventType::CardPlayed) {
                return [$activePlayerId, $inactivePlayerId];
            }
            $players[(string) $trigger->triggeringEvent->actorId] = true;
        }

        return array_keys($players) === [$inactivePlayerId]
            ? [$inactivePlayerId, $activePlayerId]
            : [$activePlayerId, $inactivePlayerId];
    }

    /**
     * Both audited formats resolve the active player's simultaneous triggers
     * first, then the inactive player's. Each controller chooses its own order.
     *
     * @param  list<TriggerInstance>  $triggers
     */
    public function plan(
        array $triggers,
        string $activePlayerId,
        string $inactivePlayerId,
    ): TriggerOrderingPlan {
        if ($activePlayerId === '' || $inactivePlayerId === '' || $activePlayerId === $inactivePlayerId) {
            throw new DomainException('INVALID_TRIGGER_ORDER_PLAYERS');
        }

        $byController = [
            $activePlayerId => [],
            $inactivePlayerId => [],
        ];
        $definitionsByController = [];
        foreach ($triggers as $trigger) {
            if (! array_key_exists($trigger->controllerPlayerId, $byController)) {
                throw new DomainException('TRIGGER_CONTROLLER_NOT_IN_MATCH');
            }
            $byController[$trigger->controllerPlayerId][] = $trigger->id;
            $definitionsByController[$trigger->controllerPlayerId][$trigger->definitionId] = true;
        }

        $groups = [];
        foreach ([$activePlayerId, $inactivePlayerId] as $controllerId) {
            if ($byController[$controllerId] === []) {
                continue;
            }
            $groups[] = [
                'controller_player_id' => $controllerId,
                'trigger_ids' => $byController[$controllerId],
                // Varias copias de la MISMA habilidad (tres Nuevos Horizontes en el Cementerio)
                // no tienen un orden que elegir: el efecto es idéntico, se activan una por una.
                'requires_choice' => count($byController[$controllerId]) > 1
                    && count($definitionsByController[$controllerId]) > 1,
            ];
        }

        return new TriggerOrderingPlan($groups);
    }
}
