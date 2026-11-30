<?php

namespace App\Domain\Game\Rules;

/**
 * Keywords de regla impresas al inicio del texto de una carta ("Guardián.
 * Errante.", "Guardián (Este Aliado no puede atacar). Puedes Barajarlo..."),
 * ver `DOC/KEYWORDS_CARTAS.md` sección 1. Sirve para reconocer una carta que
 * no está en juego (por ejemplo en el Castillo, Marduk Vengador) sin depender
 * de que esté automatizada: sólo mira las frases-palabra del comienzo, nunca
 * el resto de la habilidad ("por cada Aliado Guardián en juego" no cuenta).
 */
final class PrintedKeywords
{
    public static function has(?string $printedText, string $keyword): bool
    {
        $wanted = self::normalize($keyword);
        $text = ltrim((string) $printedText);
        // Una frase-palabra es una sola palabra, con aclaración opcional entre
        // paréntesis, terminada en punto o al final del texto; la primera frase que no lo sea corta
        // el recorrido ("Puedes Barajarlo..." no es una keyword).
        while (preg_match('/^(\p{L}+)\s*(?:\([^)]*\))?\s*(?:\.|$)/u', $text, $match) === 1) {
            if (self::normalize($match[1]) === $wanted) {
                return true;
            }
            $text = ltrim(substr($text, strlen($match[0])));
        }

        return false;
    }

    private static function normalize(string $value): string
    {
        return str_replace(
            ['á', 'é', 'í', 'ó', 'ú', 'ü'],
            ['a', 'e', 'i', 'o', 'u', 'u'],
            mb_strtolower(trim($value)),
        );
    }
}
