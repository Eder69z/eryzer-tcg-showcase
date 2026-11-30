<?php

namespace App\Domain\Game\Data;

final readonly class ConditionContext
{
    /**
     * @param  array<string,bool>  $abilityUsedThisTurn
     * @param  array<string,int>  $controlledRaceCounts
     * @param  array<string,bool>  $onlyControlsRace  "Si sólo controlas Aliados X", por raza normalizada
     * @param  array<string,bool>  $queriesWithCards  "Hay al menos una carta que cumpla esta consulta", por `queryKey()`
     */
    public function __construct(
        public string $controllerPlayerId,
        public string $activePlayerId,
        public string $phase,
        public ?string $step,
        public string $sourceInstanceId,
        public string $sourceZone,
        public int $controllerGoldCount,
        public int $opponentGoldCount,
        public bool $putGoldThisTurn,
        public bool $opponentAttackedLastTurn,
        public array $abilityUsedThisTurn = [],
        public array $controlledRaceCounts = [],
        public ?string $priorityPlayerId = null,
        public bool $damageOpportunityHeld = false,
        public array $onlyControlsRace = [],
        public int $opponentCemeteryCount = 0,
        public array $queriesWithCards = [],
        public int $controllerHandCount = 0,
        public bool $bearerDealtDamageThisTurn = false,
        public bool $sourceAttackedThisTurn = false,
        public bool $sourceEnteredThisTurn = false,
        // Dragón Cometa ("si hizo daño"): la propia fuente hizo daño este turno.
        public bool $sourceDealtDamageThisTurn = false,
        public bool $bearerAttackedLastOwnTurn = false,
        // Keshalyi IMP: tipo normalizado => el controlador jugó este turno otra carta de ese tipo.
        public array $playedOtherCardTypes = [],
        // Marcha sobre Versalles IMP: Oros que el oponente puso en juego este turno (`gold_put_counts`).
        public int $opponentGoldPutThisTurn = 0,
        // Espíritu de la Máquina IMP: número de turno de la partida (el primer turno de cada jugador es el 1 o el 2).
        public int $turnNumber = 0,
    ) {}

    /** Clave estable de una consulta de cartas dentro de `$queriesWithCards`. */
    public static function queryKey(array $query): string
    {
        return json_encode($query, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    /**
     * Clave de una condición de consulta: la consulta y, si lo pide, el mínimo de
     * cartas de un mismo dueño (Cerbero, "tres cartas de un Cementerio") o el
     * mínimo total (Termópilas, "si ese jugador controla tres o más Aliados").
     */
    public static function queryConditionKey(array $parameters): string
    {
        $minimum = (int) ($parameters['minimum_count_per_owner'] ?? 0);
        $total = (int) ($parameters['minimum_count'] ?? 0);

        return self::queryKey((array) ($parameters['query'] ?? []))
            .($minimum > 0 ? '#per_owner:'.$minimum : '')
            .($total > 0 ? '#total:'.$total : '');
    }
}
