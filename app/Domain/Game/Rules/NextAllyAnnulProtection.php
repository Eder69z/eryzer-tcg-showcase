<?php

namespace App\Domain\Game\Rules;

/**
 * Mano de Tyr ("El próximo Aliado que juegues este turno no puede ser
 * Anulado", `PROXIMO_QUE_JUEGUES(Aliado)` + `NO_ANULABLE`, Eder 2026-10-28):
 * al resolver deja una marca en `temporary_effects`; el primer Aliado que su
 * controlador JUEGUE ese turno, desde cualquier zona o sin pagar su coste, la
 * gasta. Dos marcas pendientes se refieren al mismo Aliado y se gastan juntas.
 * Un Aliado puesto en juego no se juega (DAR FX 6.3): no pasa por aquí.
 * Muralla de Escudos ("el próximo Tótem o Arma que juegues este turno, no
 * puede ser Anulado"): la marca trae `card_types`; sin la clave vale Aliado.
 */
final class NextAllyAnnulProtection
{
    public const KIND = 'next_ally_cannot_be_annulled';

    /**
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    public static function grant(array $state, string $controllerPlayerId, string $sourceInstanceId, array $cardTypes = ['Aliado']): array
    {
        $state['temporary_effects'] ??= [];
        $state['temporary_effects'][] = [
            'id' => bin2hex(random_bytes(13)),
            'kind' => self::KIND,
            'controller_player_id' => $controllerPlayerId,
            'source_instance_id' => $sourceInstanceId,
            'card_types' => array_values(array_map('strval', $cardTypes)),
            'expires' => 'turn_end',
            'created_turn' => (int) ($state['turn_number'] ?? 0),
        ];

        return $state;
    }

    /**
     * Gasta las marcas del jugador cuyo tipo coincide con la carta jugada y
     * devuelve si esa carta queda protegida.
     *
     * @param  array<string, mixed>  $state
     */
    public static function claim(array &$state, string $controllerPlayerId, string $cardType): bool
    {
        $turn = (int) ($state['turn_number'] ?? 0);
        $claimed = false;
        $remaining = [];
        foreach ((array) ($state['temporary_effects'] ?? []) as $effect) {
            if (($effect['kind'] ?? null) === self::KIND
                && (string) ($effect['controller_player_id'] ?? '') === $controllerPlayerId
                && self::matchesType((array) ($effect['card_types'] ?? ['Aliado']), $cardType)) {
                // Una marca de un turno anterior ya venció ("este turno").
                $claimed = $claimed || (int) ($effect['created_turn'] ?? -1) === $turn;

                continue;
            }
            $remaining[] = $effect;
        }
        if (count($remaining) !== count((array) ($state['temporary_effects'] ?? []))) {
            $state['temporary_effects'] = $remaining;
        }

        return $claimed;
    }

    /** @param  array<int, mixed>  $types */
    private static function matchesType(array $types, string $cardType): bool
    {
        $normalize = static fn (string $value): string => str_replace(['á', 'é', 'í', 'ó', 'ú'], ['a', 'e', 'i', 'o', 'u'], mb_strtolower(trim($value)));
        $played = $normalize($cardType);
        foreach ($types as $type) {
            if ($played !== '' && str_contains($played, $normalize((string) $type))) {
                return true;
            }
        }

        return false;
    }
}
