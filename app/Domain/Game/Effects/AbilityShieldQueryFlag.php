<?php

namespace App\Domain\Game\Effects;

/**
 * Erc (`NO_AFECTADO_POR_HABILIDADES`, Eder 13-11-2026): el Aliado protegido no
 * puede ser Objetivo de Talismanes ni de habilidades. Marca las consultas de
 * las elecciones que hacen Objetivo (DAR FX 6.4 p.20) para que
 * `EffectTargetResolver` descarte a ese Aliado, y la `fire_condition`
 * `query_has_cards` con la misma consulta, así la disparada sin Objetivo legal
 * no se activa (regla del 29-10-2026).
 *
 * Se aplica al ligar la elección a su fuente (`EffectTargetResolver::
 * bindChoiceSource()`) y al comprobar las `fire_conditions`
 * (`CompiledTriggerDefinitionProvider`), nunca a la definición leída: su hash
 * de implementación debe seguir coincidiendo con lo importado.
 *
 * No se marcan las elecciones `answered_by` (el jugador obligado elige una carta
 * propia, Desierto Eterno): eso afecta al jugador, no a la carta (FAQ FX
 * Unificado AGO25, 16. Las Erinias). Tampoco las consultas que sólo cuentan o
 * son condición: no eligen ni cambian la carta.
 */
final class AbilityShieldQueryFlag
{
    public const FLAG = 'exclude_if_shielded_from_abilities';

    /**
     * @param  array<string, mixed>  $choice
     * @return array<string, mixed>
     */
    public static function forChoice(array $choice): array
    {
        if (is_array($choice['query'] ?? null) && ! isset($choice['answered_by'])) {
            $choice['query'][self::FLAG] = true;
        }

        return $choice;
    }

    /**
     * @param  list<mixed>  $conditions
     * @param  list<mixed>  $choices
     * @return list<mixed>
     */
    public static function forFireConditions(array $conditions, array $choices): array
    {
        $targetQueries = [];
        foreach ($choices as $choice) {
            if (is_array($choice) && is_array($choice['query'] ?? null) && ! isset($choice['answered_by'])) {
                $targetQueries[] = $choice['query'];
            }
        }
        foreach ($conditions as $index => $condition) {
            if (is_array($condition) && ($condition['type'] ?? null) === 'query_has_cards'
                && in_array($condition['query'] ?? null, $targetQueries, true)) {
                $conditions[$index]['query'][self::FLAG] = true;
            }
        }

        return $conditions;
    }
}
