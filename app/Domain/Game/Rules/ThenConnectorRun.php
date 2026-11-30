<?php

namespace App\Domain\Game\Rules;

/**
 * Recorre las operaciones de un efecto aplicando el "Luego" del formato.
 *
 * Una operación con `"connector": "then"` abre un tramo nuevo (lo que va después del
 * "Luego"). Con `RequiresCompletePrevious` (Imperio, DAR IMP p. 24) el tramo nuevo sólo
 * corre si el anterior se resolvió entero, y una vez cortado no corre nada más. Con
 * `OrderOnly` (FX) todas las operaciones corren como hasta ahora.
 */
final class ThenConnectorRun
{
    private bool $segmentComplete = true;

    private bool $halted = false;

    public function __construct(private readonly ThenConnectorSemantics $semantics) {}

    public function enforcesCompletion(): bool
    {
        return $this->semantics->requiresCompletePrevious();
    }

    /** @param array<string, mixed> $operation */
    public function allows(array $operation): bool
    {
        if (! $this->enforcesCompletion()) {
            return true;
        }
        if ($this->halted) {
            return false;
        }
        if (($operation['connector'] ?? null) === 'then') {
            if (! $this->segmentComplete) {
                $this->halted = true;

                return false;
            }
        }

        return true;
    }

    /** Lo de antes del "Luego" no se pudo hacer entero: no se hace lo que sigue. */
    public function markIncomplete(): void
    {
        $this->segmentComplete = false;
    }

    public function halted(): bool
    {
        return $this->halted;
    }
}
