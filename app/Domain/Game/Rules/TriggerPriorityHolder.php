<?php

namespace App\Domain\Game\Rules;

/**
 * Quién tiene primero la prioridad para ordenar y resolver habilidades disparadas
 * simultáneas (ADR-2158, punto 5).
 *
 * - `PlayerWhoPlayedFirst` (FX): al jugar una carta va primero quien la jugó
 *   (DAR FX ago-2025, 6.1 C-E); el resto, el jugador activo (4.8).
 * - `ActivePlayerFirst` (Imperio): siempre el jugador activo primero, también en las
 *   disparadas al jugar (DAR IMP abr-2026, 6.C, p. 12, y 7.3-7.4, p. 14; Eder 20-11-2026).
 */
enum TriggerPriorityHolder: string
{
    case PlayerWhoPlayedFirst = 'player_who_played_first';
    case ActivePlayerFirst = 'active_player_first';
}
