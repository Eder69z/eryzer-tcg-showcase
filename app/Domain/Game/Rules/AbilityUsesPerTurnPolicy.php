<?php

namespace App\Domain\Game\Rules;

/**
 * Usos por turno que una habilidad tiene si la carta no dice nada (ADR-2158, punto 4).
 *
 * - Imperio: toda habilidad, activada o disparada, se usa una vez por turno salvo que
 *   la carta diga otra cosa (DAR IMP abr-2026, 7.5, p. 14). Una disparada con varios
 *   momentos ("cuando entra y sale del juego", Ciudad de los Césares) cuenta una vez
 *   por cada momento (Eder, 20-11-2026).
 * - FX: sin límite por defecto; sólo limita lo que la carta declara (`once_per_turn`).
 *
 * "La carta dice otra cosa" se expresa con el límite propio de la definición
 * (`once_per_turn`, `max_uses_per_turn`) o con `unlimited_uses_per_turn: true`.
 */
final readonly class AbilityUsesPerTurnPolicy
{
    public function __construct(
        public ?int $defaultMaxUses,
        public bool $countsPerTriggerMoment = true,
    ) {}

    public static function unlimited(): self
    {
        return new self(null);
    }

    public function limitsByDefault(): bool
    {
        return $this->defaultMaxUses !== null;
    }

    /**
     * Habilidad activada de catálogo (`MatchCatalogAbilityService`, `CardEligibilityEvaluator`).
     *
     * @param  array<string, mixed>  $ability
     * @return array<string, mixed>
     */
    public function forCatalogAbility(array $ability): array
    {
        if (! $this->limitsByDefault()
            || ($ability['unlimited_uses_per_turn'] ?? false) === true
            || array_key_exists('once_per_turn', $ability)
            || (int) ($ability['max_uses_per_turn'] ?? 0) > 0) {
            return $ability;
        }
        if ($this->defaultMaxUses === 1) {
            $ability['once_per_turn'] = true;
        } else {
            $ability['max_uses_per_turn'] = $this->defaultMaxUses;
        }

        return $ability;
    }

    /**
     * Disparada del DSL (`trigger.once_per_turn`). El uso se cuenta por instancia de la
     * carta fuente y, con `countsPerTriggerMoment`, por momento de disparo.
     *
     * @param  array<string, mixed>  $trigger
     * @return array<string, mixed>
     */
    public function forTrigger(array $trigger, string $effectKey, string $moment): array
    {
        if (! $this->limitsByDefault()
            || ($trigger['unlimited_uses_per_turn'] ?? false) === true
            || isset($trigger['once_per_turn'])
            || self::isCatalogAbilityResolution($trigger)) {
            return $trigger;
        }
        $trigger['once_per_turn'] = [
            'ability_id' => $this->countsPerTriggerMoment ? $effectKey.'@'.$moment : $effectKey,
            'scope' => 'source_instance',
            'max_uses' => $this->defaultMaxUses,
        ];

        return $trigger;
    }

    /**
     * La parte JSON de una activada de catálogo (`card_resolved` de `catalog_ability` con `follow_up: compiled_effect`)
     * es la resolución de esa activada, no otra habilidad: sus usos ya los cuenta la activada (`once_per_turn`,
     * `max_uses_per_turn`). Con su propio límite, un segundo uso permitido (Ayyappan IMP, «Hasta tres veces por turno»)
     * no resolvía nada.
     *
     * @param  array<string, mixed>  $trigger
     */
    private static function isCatalogAbilityResolution(array $trigger): bool
    {
        return ($trigger['type'] ?? null) === 'card_resolved'
            && (array) data_get($trigger, 'event_requirements.resolution_kind', []) === ['catalog_ability']
            && in_array('compiled_effect', (array) data_get($trigger, 'event_requirements.follow_up', []), true);
    }

    /**
     * Activada del DSL (condición `once_per_turn`).
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function forActivatedPayload(array $payload, string $effectKey): array
    {
        if (! $this->limitsByDefault()
            || data_get($payload, 'trigger.type') !== 'activated'
            || data_get($payload, 'trigger.unlimited_uses_per_turn') === true
            || collect((array) ($payload['conditions'] ?? []))->contains('type', 'once_per_turn')) {
            return $payload;
        }
        $payload['conditions'] = [
            ...array_values((array) ($payload['conditions'] ?? [])),
            ['type' => 'once_per_turn', 'ability_id' => $effectKey, 'scope' => 'source_instance'],
        ];

        return $payload;
    }
}
