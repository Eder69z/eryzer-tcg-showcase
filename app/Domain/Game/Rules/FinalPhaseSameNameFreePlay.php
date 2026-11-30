<?php

namespace App\Domain\Game\Rules;

/**
 * `PERMISO_JUGAR_EN_FASE_FINAL` (Vuelo Druida, chat de control 13-11-2026): "En la
 * Fase Final, tu oponente puede jugar una carta con el mismo nombre, sin pagar su
 * coste". Efecto temporal sobre la carta que subió (ya en la mano de su dueño, que
 * controla la disparada concedida); vence al terminar el turno en que se resolvió.
 * `CompiledTriggerDefinitionProvider` lo traduce a
 * `fx.vuelo-druida-fx.final_phase_same_name_free_play`, que se ofrece en el paso a.
 * de la Fase Final de este turno (DAR FX 7.D p.25), sea de quien sea el turno.
 */
final class FinalPhaseSameNameFreePlay
{
    public const KIND = 'final_phase_same_name_free_play_watch';

    /**
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    public static function grant(array $state, string $targetInstanceId, string $sourceInstanceId): array
    {
        $turn = (int) ($state['turn_number'] ?? 1);
        $state['temporary_effects'] ??= [];
        $state['temporary_effects'][] = [
            'id' => 'final-phase-same-name-'.$sourceInstanceId.'-'.$targetInstanceId.'-'.$turn,
            'kind' => self::KIND,
            'source_instance_id' => $sourceInstanceId,
            'target_instance_id' => $targetInstanceId,
            'expires' => 'turn_end',
            'created_turn' => $turn,
            'expires_when' => ['event' => 'turn_ended', 'turn' => $turn],
        ];

        return $state;
    }
}
