<?php

namespace App\Domain\Game\Rules;

/**
 * Cada paso de una carta por el Cementerio lleva su propio identificador
 * (`metadata_json[KEY]`, lo pone `MatchCardInstance` al entrar y lo quita al
 * salir). Un efecto concedido a una carta del Cementerio (Corona Feral: "gane
 * Exhumar por el turno") guarda el de ese momento y sólo vale mientras coincida:
 * si la carta sale y vuelve es una carta nueva (DAR FX 2, p.6), salga por donde salga.
 */
final class CemeteryStay
{
    public const KEY = 'cemetery_stay_id';

    public const EFFECT_KEY = 'target_cemetery_stay_id';

    /** @param  array<string, mixed>  $effect */
    public static function applies(array $effect, ?string $currentStayId): bool
    {
        $required = $effect[self::EFFECT_KEY] ?? null;

        return $required === null || ($currentStayId !== null && (string) $required === $currentStayId);
    }
}
