<?php

namespace App\Domain\Game\Contracts;

use App\Domain\Game\Data\RuleSetIdentity;
use App\Domain\Game\Data\TurnStructurePolicy;
use App\Domain\Game\Enums\GameFormat;
use App\Domain\Game\Rules\AbilityUsesPerTurnPolicy;
use App\Domain\Game\Rules\CostReductionFloorPolicy;
use App\Domain\Game\Rules\PutIntoPlayPolicy;
use App\Domain\Game\Rules\ThenConnectorSemantics;
use App\Domain\Game\Rules\TriggerPriorityHolder;

interface FormatRuleSet
{
    public function identity(): RuleSetIdentity;

    /** @return list<string> */
    public function cardPlayPipeline(): array;

    /** @return list<string> */
    public function groupingPipeline(): array;

    /** @return list<string> */
    public function finalPhasePipeline(): array;

    public function turnStructure(): TurnStructurePolicy;

    public function minimumEffectiveGoldCost(): int;

    public function putIntoPlay(): PutIntoPlayPolicy;

    public function talismanWarPassesToClose(): int;

    /** Piso de "reduce el coste" y de "cuesta N Oros menos" (ADR-2158, punto 1). */
    public function costReductionFloor(): CostReductionFloorPolicy;

    /** Mínimo de una elección "hasta N" (ADR-2158, punto 2). */
    public function upToMinimumSelection(): int;

    /** Significado del conector "Luego" (ADR-2158, punto 3). */
    public function thenConnectorSemantics(): ThenConnectorSemantics;

    /** Usos por turno de una habilidad que no los declara (ADR-2158, punto 4). */
    public function abilityUsesPerTurn(): AbilityUsesPerTurnPolicy;

    /** Quién ordena y resuelve primero las disparadas simultáneas (ADR-2158, punto 5). */
    public function triggerPriorityHolder(): TriggerPriorityHolder;

    /**
     * Motor de turno que recorre la partida: fases, ventanas, combate, daño y Fase Final
     * (ADR-2158: Imperio usa el de FX). El motor pregunta esto en vez de comparar el formato.
     */
    public function engineFamily(): GameFormat;

    /** Máximo de Oros de la mano que permite el Mulligan gratuito, o null si el formato no lo tiene. */
    public function freeMulliganMaxGold(): ?int;

    /** ¿Una carta sin habilidad (texto vacío o "-") se juega sin entrada propia de catálogo? */
    public function playsCardsWithoutAbility(): bool;
}
