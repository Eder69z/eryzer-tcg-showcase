<?php

namespace App\Domain\Game\Rules;

/**
 * Qué texto de carta se le muestra al rival cuando responde a UNA habilidad o
 * efecto puntual de la pila: sólo la cláusula que se está resolviendo, nunca el
 * texto completo de una carta con varias habilidades.
 *
 * `source.ability_text` es esa cláusula (literal, tomada del texto impreso);
 * `source.card_text` es el texto completo con el que la entrada cita su origen
 * y sólo se usa como respaldo cuando la carta tiene una única cláusula o la
 * entrada todavía no declara la suya.
 */
final class AbilityDisplayText
{
    /** @param array<string, mixed> $source */
    public static function for(array $source, ?string $fallback = null): ?string
    {
        foreach ([$source['ability_text'] ?? null, $source['card_text'] ?? null, $fallback] as $candidate) {
            if (is_string($candidate) && trim($candidate) !== '') {
                return $candidate;
            }
        }

        return null;
    }
}
