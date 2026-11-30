<?php

namespace App\Domain\Game\Rules;

/**
 * `REEMPLAZAR_RAZA` (Hugin y Munin: "gana las habilidades de un Aliado o Tótem [...]
 * reemplazando todas las referencias de Raza a Eterno"). La carta que gana las
 * habilidades lleva el `master_slug` de la elegida con una marca (`xalpen-fx@raza:Eterno`).
 * Cada catálogo busca por el slug base y pasa lo que devuelve por `apply()`, así que
 * condiciones, Objetivos, costes, búsquedas y textos nombran la nueva Raza.
 *
 * Se reemplaza un valor de texto que sea exactamente una Raza (`'race' => 'Sombra'`,
 * `'races' => ['Bárbaro']`) y, en los textos que se muestran, la Raza como palabra
 * suelta. Un nombre de carta que contenga una Raza ("Dragón Fomoriano") no se toca.
 */
final class RaceReferenceReplacement
{
    private const MARKER = '@raza:';

    /** Razas de las cartas FX sincronizadas en `external_cards`. */
    private const RACES = [
        'Ancestral', 'Bárbaro', 'Bestia', 'Caballero', 'Dragón', 'Eterno', 'Guerrero', 'Héroe', 'Sacerdote', 'Sombra',
    ];

    private const TEXT_KEYS = ['label', 'public_label', 'card_text', 'ability_text', 'prompt'];

    /** @return list<string> */
    public static function races(): array
    {
        return self::RACES;
    }

    public static function mark(string $masterSlug, string $race): string
    {
        return self::split($masterSlug)[0].self::MARKER.$race;
    }

    /** @return array{0: string, 1: string|null} slug base y Raza de reemplazo */
    public static function split(string $masterSlug): array
    {
        $position = mb_strpos($masterSlug, self::MARKER);

        return $position === false
            ? [$masterSlug, null]
            : [mb_substr($masterSlug, 0, $position), mb_substr($masterSlug, $position + mb_strlen(self::MARKER))];
    }

    public static function apply(mixed $value, ?string $race, ?string $key = null): mixed
    {
        if ($race === null || $race === '') {
            return $value;
        }
        if (is_array($value)) {
            $replaced = [];
            foreach ($value as $childKey => $child) {
                $replaced[$childKey] = self::apply($child, $race, is_string($childKey) ? $childKey : $key);
            }

            return $replaced;
        }
        if (! is_string($value)) {
            return $value;
        }
        if (self::isRace($value)) {
            return $race;
        }

        return $key !== null && (in_array($key, self::TEXT_KEYS, true) || str_ends_with($key, '_prompt'))
            ? self::replaceInText($value, $race)
            : $value;
    }

    public static function replaceInText(string $text, string $race): string
    {
        $pattern = '/(?<![\p{L}])('.implode('|', array_map(fn (string $name): string => preg_quote($name, '/'), self::RACES)).')(?![\p{L}])/u';

        return (string) preg_replace($pattern, $race, $text);
    }

    private static function isRace(string $value): bool
    {
        $normalized = mb_strtolower(trim($value));

        return in_array($normalized, array_map(mb_strtolower(...), self::RACES), true);
    }
}
