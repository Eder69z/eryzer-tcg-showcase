<?php

namespace App\Domain\Game\Rules;

/**
 * Qué significa el conector "Luego" en cada formato (ADR-2158, punto 3).
 *
 * - `OrderOnly` (FX): "Luego" sólo ordena los pasos; los Objetivos de todo el efecto se
 *   declaran al jugar o activar y el resultado es 0 o 100 % (convención Eryzer,
 *   `DOC/KEYWORDS_CARTAS.md` sección 5, `LUEGO`).
 * - `RequiresCompletePrevious` (Imperio): lo de antes del "Luego" debe resolverse por
 *   completo para hacer lo de después; lo de después no hace Objetivo y no se le puede
 *   responder. Resultado 0, 50 o 100 % (DAR IMP abr-2026, glosario "Luego", p. 24).
 */
enum ThenConnectorSemantics: string
{
    case OrderOnly = 'order_only';
    case RequiresCompletePrevious = 'requires_complete_previous';

    public function requiresCompletePrevious(): bool
    {
        return $this === self::RequiresCompletePrevious;
    }

    public function declaresTargetsAfterThenAtPlay(): bool
    {
        return $this === self::OrderOnly;
    }
}
