<?php

namespace App\Domain\Game\Rules;

use App\Domain\Game\Data\DamageAssignmentState;
use App\Domain\Game\Data\DamageOpportunityWindow;
use App\Domain\Game\Enums\DamageAssignmentStep;
use App\Domain\Game\Enums\GameFormat;
use Closure;
use DomainException;

final class DamageOpportunityPolicy
{
    /**
     * @param  list<DamageAssignmentStep>  $stepsWithPlayableResponses  Ventanas donde alguna carta
     *                                                                  automatizada puede actuar. Las demás se
     *                                                                  siguen recorriendo, pero se omiten.
     */
    public function __construct(
        private readonly array $stepsWithPlayableResponses = [DamageAssignmentStep::BeforeDamageResponses],
    ) {}

    public function open(
        GameFormat $format,
        DamageAssignmentStep $step,
        string $activePlayerId,
        string $defendingPlayerId,
    ): DamageOpportunityWindow {
        $players = match ($step) {
            DamageAssignmentStep::BeforeDamageResponses,
            DamageAssignmentStep::AfterDamageResponses => [$defendingPlayerId],
            DamageAssignmentStep::DestructionPrevention => [$activePlayerId, $defendingPlayerId],
            default => throw new DomainException('INVALID_DAMAGE_OPPORTUNITY_STEP'),
        };
        if ($format === GameFormat::Imperio && $step !== DamageAssignmentStep::BeforeDamageResponses) {
            throw new DomainException('DAMAGE_OPPORTUNITY_NOT_DEFINED_FOR_FORMAT');
        }

        return new DamageOpportunityWindow($step, $players);
    }

    /**
     * ¿Existe alguna carta o habilidad automatizada que alguien pueda usar dentro
     * de esta ventana?
     *
     * Por defecto sólo "antes de recibir daño": Alicanto y Piruquina (su
     * condición `damage_opportunity_held` sólo se cumple en ese paso, ver
     * `MatchEffectConditionGuard`). Las respuestas de carta de FX exigen una
     * cadena de respuestas abierta (`ImperioResponseEligibility`) y estas
     * ventanas no la abren; `destruction_preventions` no lo escribe ninguna
     * carta todavía. Quien automatice una carta que se use en "después de
     * recibir daño" o en "prevención de destrucción" agrega ese paso a
     * `$stepsWithPlayableResponses`: la ventana vuelve a abrirse sola, sin
     * tocar la secuencia ni el resto de la lógica.
     */
    public function hasPlayableResponses(DamageAssignmentStep $step): bool
    {
        return in_array($step, $this->stepsWithPlayableResponses, true);
    }

    /**
     * Se llama cada vez que `damage_assignment` llega a un paso nuevo. Si el
     * paso en curso es una ventana de oportunidad la abre; si nadie puede usar
     * nada en ella, la omite y avanza (sin ventana abierta, con la prioridad
     * de vuelta en el jugador activo, igual que al cerrarla con un pase): "Ceder
     * prioridad" sin ninguna carta que jugar sólo hace perder tiempo.
     *
     * "Nadie puede usar nada" son dos preguntas: ¿alguna carta automatizada actúa
     * en este paso? (`hasPlayableResponses()`) y, si sí, ¿alguno de los titulares
     * de la ventana tiene una utilizable ahora? (`$holderCanAct`, que sabe de
     * manos y zonas y por eso se inyecta). Sin `$holderCanAct` se asume que sí:
     * ante la duda la ventana se abre.
     *
     * @param  array<string, mixed>  $state
     * @param  (Closure(DamageAssignmentStep, string): bool)|null  $holderCanAct
     * @return array{state: array<string, mixed>, skipped: list<string>}
     */
    public function enterCurrentStep(array $state, GameFormat $format, ?Closure $holderCanAct = null): array
    {
        $skipped = [];
        while (true) {
            $damage = DamageAssignmentState::fromArray((array) ($state['damage_assignment'] ?? []));
            $step = $damage->current();
            if (! in_array($step, [
                DamageAssignmentStep::BeforeDamageResponses,
                DamageAssignmentStep::AfterDamageResponses,
                DamageAssignmentStep::DestructionPrevention,
            ], true)) {
                break;
            }

            $window = $this->open(
                $format,
                $step,
                (string) data_get($state, 'combat.attacking_player_id'),
                (string) data_get($state, 'combat.defending_player_id'),
            );
            if ($this->hasPlayableResponses($step) && $this->anyHolderCanAct($window, $holderCanAct)) {
                $state['damage_opportunity_window'] = $window->toArray();
                $state['priority_player_id'] = $window->holderPlayerId();
                break;
            }

            $state['damage_assignment'] = $damage->advance()->toArray();
            $state['damage_opportunity_window'] = null;
            $state['priority_player_id'] = $state['active_player_id'] ?? null;
            $skipped[] = $step->value;
        }

        return ['state' => $state, 'skipped' => $skipped];
    }

    /** @param  (Closure(DamageAssignmentStep, string): bool)|null  $holderCanAct */
    private function anyHolderCanAct(DamageOpportunityWindow $window, ?Closure $holderCanAct): bool
    {
        if ($holderCanAct === null) {
            return true;
        }
        foreach ($window->playerOrder as $playerId) {
            if ($holderCanAct($window->step, $playerId)) {
                return true;
            }
        }

        return false;
    }
}
