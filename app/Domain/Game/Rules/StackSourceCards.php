<?php

namespace App\Domain\Game\Rules;

/**
 * Cartas que se están jugando: mientras su `play_card`/`response_card` sigue
 * en la pila, la carta conserva `zone_code = hand`, pero ya no está
 * disponible en la Mano. No puede pagar costes de Mano (Descartar, Barajar,
 * Desterrar, Mostrar) de otra carta o habilidad: Dioses Caídos dejaba
 * descartar el Aliado que se estaba jugando (2026-10-05).
 */
final class StackSourceCards
{
    /**
     * @param  array<string, mixed>  $state
     * @return list<string>
     */
    public static function inHand(array $state): array
    {
        $ids = [];
        // Mientras se resuelven sus disparadas del paso C (Tesoros Imperiales), la jugada
        // espera aparcada fuera de la pila (`PlayedCardTriggers::PARKED_KEY`): la carta
        // sigue jugándose y no vuelve a la Mano.
        $stacks = [
            ...(array) ($state['action_stack'] ?? []),
            ...(array) ($state['parked_played_chain']['action_stack'] ?? []),
            // Lo mismo con las cadenas aparcadas por las disparadas de un coste (`CostPaidTriggers`).
            ...array_merge(...array_map(
                static fn (mixed $chain): array => (array) ($chain['action_stack'] ?? []),
                array_values((array) ($state['parked_cost_chains'] ?? [])),
            )),
        ];
        foreach ($stacks as $item) {
            if (in_array((string) ($item['kind'] ?? ''), ['play_card', 'response_card'], true)
                && (string) ($item['source_zone'] ?? 'hand') === 'hand'
                && (string) ($item['source_instance_id'] ?? '') !== '') {
                $ids[] = (string) $item['source_instance_id'];
            }
        }

        return array_values(array_unique($ids));
    }
}
