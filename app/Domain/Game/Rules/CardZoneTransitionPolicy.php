<?php

namespace App\Domain\Game\Rules;

use DomainException;

final class CardZoneTransitionPolicy
{
    private const PLAY_ZONES = ['gold_reserve', 'paid_gold', 'defense_line', 'attack_line', 'support_line'];

    /** @param list<string> $keywords */
    public function assertEffectMoveAllowed(
        string $sourceZone,
        string $destinationZone,
        array $keywords,
    ): void {
        $normalized = array_map([$this, 'normalize'], $keywords);
        $inPlay = in_array($sourceZone, [
            'gold_reserve', 'paid_gold', 'defense_line', 'attack_line', 'support_line',
        ], true);

        // `NO_PUEDE_SALIR_DEL_JUEGO` (Yolao de Tebas, Eder 2026-10-03): ninguna
        // salida del juego (Destruir, Desterrar, Barajar, Subir). Moverse
        // entre zonas de juego no es salir (DAR FX 8.4, 8.11, 8.12 y 8.23).
        if ($inPlay
            && ! in_array($destinationZone, self::PLAY_ZONES, true)
            && in_array('cannot_leave_play', $normalized, true)) {
            throw new DomainException('CARD_CANNOT_LEAVE_PLAY');
        }
        if ($inPlay
            && $destinationZone === 'banishment'
            && in_array('indesterrable', $normalized, true)) {
            throw new DomainException('CARD_IS_UNBANISHABLE');
        }
        if ($inPlay
            && $destinationZone === 'castle'
            && in_array('cannot_be_shuffled', $normalized, true)) {
            throw new DomainException('CARD_CANNOT_BE_SHUFFLED');
        }
    }

    private function normalize(string $value): string
    {
        return str_replace(
            ['á', 'é', 'í', 'ó', 'ú', 'ü'],
            ['a', 'e', 'i', 'o', 'u', 'u'],
            mb_strtolower(trim($value)),
        );
    }
}
