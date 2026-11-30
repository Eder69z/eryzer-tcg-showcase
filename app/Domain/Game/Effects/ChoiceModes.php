<?php

namespace App\Domain\Game\Effects;

/**
 * «Elige dos» / «Elige hasta dos efectos» (ADR-2245, pedido 25 del chat 2): una elección `option`
 * cuyas opciones son combinaciones de modos unidas con `+` («draw+mill»), sin repetir modo. Una
 * regla `contains` pregunta si un modo está en lo elegido; en una elección de cartas (lista de
 * ids), si esa carta está entre las elegidas.
 */
final class ChoiceModes
{
    public const SEPARATOR = '+';

    public static function contains(mixed $selected, mixed $mode): bool
    {
        $values = is_array($selected)
            ? array_map('strval', $selected)
            : (is_scalar($selected) && ! is_bool($selected) ? explode(self::SEPARATOR, (string) $selected) : []);

        return in_array((string) $mode, $values, true);
    }

    /** ¿Repite algún modo esta opción compuesta? */
    public static function repeatsMode(string $value): bool
    {
        $parts = explode(self::SEPARATOR, $value);

        return count($parts) !== count(array_unique($parts));
    }
}
