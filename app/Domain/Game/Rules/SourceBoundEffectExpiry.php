<?php

namespace App\Domain\Game\Rules;

/**
 * Efectos temporales con `expires: source_leaves_play` ("mientras este Aliado
 * esté en juego", Yolao de Tebas): terminan en cuanto su fuente sale del juego
 * y no reviven si esa misma instancia vuelve a entrar (la instancia conserva
 * su `id`, así que no basta con mirar la zona de la fuente).
 */
final class SourceBoundEffectExpiry
{
    public const EXPIRES = 'source_leaves_play';

    /** Efectos guardados sobre una carta que sólo existen mientras esa estadía en juego dura. */
    // `cannot_attack`: Despertar de la Hidra lo deja permanente; al volver es una carta nueva.
    // `strength_lock`: Procesión (`CopiedStrengthLock`); si el Aliado vuelve, es una carta nueva.
    // `leave_play_replacement`: Amenaza a los Reinos; al volver a entrar es una carta nueva.
    private const IN_PLAY_KINDS = ['grant_keyword', 'lose_keyword', 'modify_strength', 'set_strength', 'cannot_attack', 'cannot_block', 'strength_lock', 'leave_play_replacement'];

    /** A new stay in play resets instance limits, never a name-wide lock such as Red de Plata. */
    public function resetUsageOnEntry(array $state, string $sourceInstanceId, string $entryId): array
    {
        if (($state['ability_entry_events'][$sourceInstanceId] ?? null) === $entryId) {
            return $state;
        }
        foreach (array_keys((array) ($state['ability_usage'] ?? [])) as $key) {
            $parts = explode(':', (string) $key, 3);
            if (count($parts) === 3 && $parts[1] === $sourceInstanceId) {
                unset($state['ability_usage'][$key]);
            }
        }
        $state['ability_entry_events'][$sourceInstanceId] = $entryId;

        return $state;
    }

    /**
     * `$entryActionId`: la entrada en juego que se está procesando. Un efecto
     * concedido justo por esa entrada (`entry_action_id`, Dragón Fomoriano) es de
     * este paso por el juego y no se poda.
     *
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    public function prune(array $state, string $sourceInstanceId, ?string $entryActionId = null): array
    {
        if (! isset($state['temporary_effects'])) {
            return $state;
        }
        $state['temporary_effects'] = array_values(array_filter(
            (array) $state['temporary_effects'],
            static fn ($effect): bool => ! (is_array($effect)
                && (($effect['expires'] ?? null) === self::EXPIRES
                    && (string) ($effect['source_instance_id'] ?? '') === $sourceInstanceId
                    && ($entryActionId === null || (string) ($effect['entry_action_id'] ?? '') !== $entryActionId)
                    // Nobunaga Udajin (`MIENTRAS_ELEGIDO_EN_JUEGO`): la protección
                    // también termina si sale la carta protegida (DAR FX 3.1.1).
                    || ($effect['ends_when_target_leaves'] ?? false) === true
                    && (string) ($effect['target_instance_id'] ?? '') === $sourceInstanceId
                    && ($entryActionId === null || (string) ($effect['entry_action_id'] ?? '') !== $entryActionId)
                    // Fuerza "permanentemente" (Carlomagno, `PERMANENTE_FUERZA`):
                    // vale mientras esa misma instancia siga en juego; si sale o
                    // vuelve a entrar es una carta nueva (DAR FX 3.1.1).
                    // Entrenamiento la concede al entrar (`entry_action_id`).
                    || ($effect['expires'] ?? null) === 'permanent'
                    && ($effect['kind'] ?? null) === 'modify_strength'
                    && (string) ($effect['target_instance_id'] ?? '') === $sourceInstanceId
                    && ($entryActionId === null || (string) ($effect['entry_action_id'] ?? '') !== $entryActionId)
                    // Al SALIR del juego (sin `$entryActionId`) también terminan los efectos "por el turno"
                    // sobre la carta: si vuelve ese mismo turno es una carta nueva (DAR FX 2.1 p.5, 3.1.1).
                    // No se poda al entrar: Sigfodr concede Furia justo al entrar sin `entry_action_id`.
                    || $entryActionId === null
                    && in_array($effect['kind'] ?? null, self::IN_PLAY_KINDS, true)
                    && (string) ($effect['target_instance_id'] ?? '') === $sourceInstanceId)),
        ));

        return $state;
    }

    /**
     * "Pierde su habilidad" (Corona de Wessex, Apofis del Caos) vale para la
     * carta mientras sigue en juego: si sale y vuelve a entrar es una carta
     * nueva y recupera su habilidad (confirmado con Eder 2026-09-26), aunque
     * conserve el mismo `id`. Se limpia al (re)entrar, no al salir: Padre
     * Dagón suprime antes de Destruir justamente para que no se disparen sus
     * "cuando sea Destruido". Con `$keepEntrySuppression` se respeta la que se
     * aplica justo al entrar (El Caleuche, `on_entry`).
     *
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    public function forgetSuppressionOf(array $state, string $targetInstanceId, bool $keepEntrySuppression = false): array
    {
        if (! isset($state['temporary_effects'])) {
            return $state;
        }
        $state['temporary_effects'] = array_values(array_filter(
            (array) $state['temporary_effects'],
            static fn ($effect): bool => ! (is_array($effect)
                // Traición: el nombre perdido se recupera igual que la habilidad.
                && in_array($effect['kind'] ?? null, ['suppress_abilities', NameLoss::KIND], true)
                && (string) ($effect['target_instance_id'] ?? '') === $targetInstanceId
                && ! ($keepEntrySuppression && ($effect['on_entry'] ?? false) === true)),
        ));

        return $state;
    }
}
