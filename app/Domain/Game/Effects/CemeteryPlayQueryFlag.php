<?php

namespace App\Domain\Game\Effects;

/**
 * Anu ("No se pueden jugar cartas de los Cementerios", DAR FX 4.3 y 6.4): marca
 * en una definición de efecto las consultas cuyas cartas se JUEGAN desde un
 * Cementerio (`play_cemetery_card_free`), para que `EffectTargetResolver` las
 * descarte mientras rige la continua. Se aplica al leer la versión
 * (`CardEffectVersion::definition_json`), nunca se guarda: los JSON importados
 * siguen inmutables y una carta nueva que use el opcode queda cubierta sola.
 *
 * - La elección que nombra la operación (`target`/`targets` = `choice:<key>`)
 *   recibe `exclude_if_cannot_play_from_cemetery`; también la `fire_condition`
 *   `query_has_cards` con la misma consulta, así la disparada sin Objetivo legal
 *   no se activa (regla del 29-10-2026). Otras `fire_conditions` (Knochen
 *   Destierra primero) no se tocan.
 * - Con `target: source` desde el Cementerio (Lahmu se juega a sí misma) se
 *   añade una `fire_condition` que sólo falla con la continua en juego.
 */
final class CemeteryPlayQueryFlag
{
    public const FLAG = 'exclude_if_cannot_play_from_cemetery';

    /**
     * @param  array<string, mixed>  $definition
     * @return array<string, mixed>
     */
    public static function annotate(array $definition): array
    {
        $operations = array_filter(
            (array) ($definition['operations'] ?? []),
            fn (mixed $operation): bool => is_array($operation) && ($operation['opcode'] ?? null) === 'play_cemetery_card_free',
        );
        if ($operations === []) {
            return $definition;
        }

        $choiceKeys = [];
        $playsSource = false;
        foreach ($operations as $operation) {
            foreach ((array) ($operation['targets'] ?? $operation['target'] ?? []) as $target) {
                if (is_string($target) && str_starts_with($target, 'choice:')) {
                    $choiceKeys[] = substr($target, 7);
                } elseif ($target === 'source') {
                    $playsSource = true;
                }
            }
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

        if ($playsSource && in_array('cemetery', (array) data_get($definition, 'trigger.source_zones', []), true)) {
            $definition['trigger']['fire_conditions'][] = [
                'type' => 'query_has_cards',
                'query' => ['owner' => 'controller', 'zones' => ['cemetery'], 'exclude_gold' => true, self::FLAG => true],
            ];
        }

        return $definition;
    }
}
