<?php

namespace App\Domain\Game\Effects;

/**
 * "Cuando entra en juego, puedes Desterrar un Aliado X de tu Cementerio para…" (los Tronos):
 * la disparada es opcional, pero quien la anuncia paga su coste (DAR FX 8.9). No usarla es
 * «Rechazar»; anunciarla sin elegir el coste la gastaba sin efecto (Trono de Divinidad,
 * MCH-BA8WX45, 10-11-2026). La elección que paga una operación `stage: cost` pasa a
 * `required_if_available` (sólo de una carta): obligatoria mientras tenga opciones legales.
 */
final class OptionalTriggerCost
{
    /**
     * @param  array<string, mixed>  $definition  definición compilada de la disparada
     * @param  list<array<string, mixed>>  $choices
     * @return list<array<string, mixed>>
     */
    public static function requireCostChoices(array $definition, array $choices): array
    {
        if (! (bool) data_get($definition, 'trigger.optional', false)) {
            return $choices;
        }
        $costKeys = [];
        foreach ((array) ($definition['operations'] ?? []) as $operation) {
            if (($operation['stage'] ?? null) !== 'cost' || isset($operation['when_choice'])) {
                continue;
            }
            foreach ([$operation['target'] ?? null, $operation['targets'] ?? null] as $reference) {
                if (is_string($reference) && str_starts_with($reference, 'choice:')) {
                    $costKeys[] = substr($reference, strlen('choice:'));
                }
            }
        }
        foreach ($choices as $index => $choice) {
            if (in_array((string) ($choice['key'] ?? ''), $costKeys, true)
                // Un coste de varias cartas puede ser 0 de verdad (Dakini, Aliado de coste 0).
                && ($choice['type'] ?? null) === 'single_card'
                && ($choice['optional'] ?? false)) {
                $choices[$index]['required_if_available'] = true;
            }
        }

        return $choices;
    }
}
