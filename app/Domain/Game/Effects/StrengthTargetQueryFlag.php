<?php

namespace App\Domain\Game\Effects;

/**
 * Reina Élfica ("Los Aliados oponentes […] no pueden modificar su Fuerza"), Procesión,
 * Castigo Lunar, Kuzuryu: un Aliado que no puede modificar su Fuerza no es Objetivo
 * válido de un efecto que sólo le cambia la Fuerza. DAR FX agosto-2025, 6.4 p.21: "Se
 * consideran objetivos válidos aquellas cartas que permitan resolver la habilidad o
 * talismán en la sección […] para la que se está seleccionando"; FAQ FX Unificado AGO25
 * n.º 32 (Xalpen), p.16: hace falta "al menos un Aliado que pueda modificar su fuerza
 * para poder utilizar la Habilidad".
 *
 * Igual que `CemeteryPlayQueryFlag`, se aplica al leer la versión
 * (`CardEffectVersion::definition_json`) y nunca se guarda: los JSON importados siguen
 * inmutables y una carta nueva queda cubierta sola.
 *
 * - Sólo la elección a la que TODAS sus operaciones le cambian la Fuerza
 *   (`modify_strength`, `swap_strength`) recibe `exclude_if_strength_immune`. Si otra
 *   operación también la usa (Rhobar, Yolao: Fuerza y una habilidad), esa parte sí se
 *   resuelve y la consulta no cambia.
 * - La `fire_condition` `query_has_cards` con la misma consulta también se marca: sin
 *   Objetivo legal la disparada no se activa (regla del 29-10-2026).
 */
final class StrengthTargetQueryFlag
{
    public const FLAG = 'exclude_if_strength_immune';

    private const STRENGTH_OPCODES = ['modify_strength', 'swap_strength'];

    /**
     * @param  array<string, mixed>  $definition
     * @return array<string, mixed>
     */
    public static function annotate(array $definition): array
    {
        $opcodesByChoice = [];
        foreach ((array) ($definition['operations'] ?? []) as $operation) {
            if (! is_array($operation)) {
                continue;
            }
            foreach ((array) ($operation['targets'] ?? $operation['target'] ?? []) as $target) {
                if (is_string($target) && str_starts_with($target, 'choice:')) {
                    $opcodesByChoice[substr($target, 7)][] = (string) ($operation['opcode'] ?? '');
                }
            }
        }
        $choiceKeys = array_keys(array_filter(
            $opcodesByChoice,
            fn (array $opcodes): bool => array_diff($opcodes, self::STRENGTH_OPCODES) === [],
        ));
        if ($choiceKeys === []) {
            return $definition;
        }

        $originalQueries = [];
        foreach ((array) ($definition['choices'] ?? []) as $index => $choice) {
            if (is_array($choice) && in_array($choice['key'] ?? null, $choiceKeys, true) && is_array($choice['query'] ?? null)) {
                $originalQueries[] = $choice['query'];
                $definition['choices'][$index]['query'][self::FLAG] = true;
            }
        }

        foreach ((array) data_get($definition, 'trigger.fire_conditions', []) as $index => $condition) {
            if (is_array($condition) && ($condition['type'] ?? null) === 'query_has_cards'
                && in_array($condition['query'] ?? null, $originalQueries, true)) {
                $definition['trigger']['fire_conditions'][$index]['query'][self::FLAG] = true;
            }
        }

        return $definition;
    }
}
