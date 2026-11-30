<?php

namespace App\Domain\Game\Rules;

/**
 * Legado de Fantina ("Sólo puedes jugarlo cuando tu oponente juegue un
 * Talismán. Copia el efecto de este Talismán.", `COPIAR_EFECTO`, Eder
 * 2026-10-28): decide qué Talismán se copia y entrega su definición ya
 * limpia, reutilizando la del propio Talismán en `CardResponseCatalog` (si
 * tiene una que se juega desde la mano) o en `CardPlayCatalog`.
 *
 * - Sólo justo al jugarse el Talismán: tiene que ser el tope de la pila y la
 *   ventana abierta para él (`opened_for_stack_id`).
 * - Se copia el EFECTO, no la carta: sin costes adicionales ni alternativos,
 *   sin "Anularlo cuesta…", "No puede ser Anulado", Exhumar, Única ni
 *   "Cuando lo juegues, Destiérralo". Legado paga su propio coste y va a su
 *   Cementerio al resolver.
 * - "Oponente" en el texto copiado es el rival de quien juega Legado (la
 *   elegibilidad ya lo mide contra el que mira), y la copia busca su propio
 *   Objetivo: sin uno válido, Legado no se ofrece (DAR FX 6.4).
 * - Con varios modos (Necromancia, Morir de Pie, Sacrificio de Nanna) copia los
 *   ya elegidos para el Talismán, con Objetivos nuevos (Eder 2026-10-30): si se
 *   jugó para Anular y Robar, Legado Anula y Roba; sin Objetivo legal para uno de
 *   ellos, no se ofrece.
 * - Contra otro Legado se copia el Talismán original (`copied_master_slug`).
 */
final class TalismanEffectCopy
{
    public const EFFECT = 'copy_opponent_talisman';

    private const COPY_ID_PREFIX = 'fx.legado_de_fantina.copy:';

    /** Costes y propiedades de la carta copiada que no forman parte de su efecto. */
    private const RESPONSE_KEYS_NOT_COPIED = [
        'immediate_disposition', 'additional_hand_count', 'optional_hand_discount', 'cemetery_cost',
        'move_allies_cost', 'response_cost', 'played_from_cemetery', 'hand_ability',
        'required_mode_groups', 'cannot_be_cancelled', 'ability_id',
    ];

    private const RESPONSE_REQUIREMENTS_NOT_COPIED = ['unique_available', 'shuffle_one_hand_card'];

    private const PLAY_KEYS_NOT_COPIED = [
        'banish_on_announce', 'alternate_cost', 'additional_cost', 'cannot_be_annulled',
        'cannot_be_annulled_min_allies_in_play', 'cannot_be_annulled_without_own_allies_cost_at_most',
        'unannullable_and_banished_without_own_cemetery_talismans', 'keywords', 'control_limit', 'discount_ally_maximum_cost', 'discount_gold_amount',
    ];

    public function __construct(
        private readonly CardResponseCatalog $responses = new CardResponseCatalog,
        private readonly CardPlayCatalog $plays = new CardPlayCatalog,
    ) {}

    public function isCopier(?string $masterSlug): bool
    {
        return ($this->plays->playFor($masterSlug)['effect'] ?? null) === self::EFFECT;
    }

    /**
     * El Talismán oponente recién jugado que puede copiarse, o null.
     *
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>|null
     */
    public function copiedItem(array $state, string $viewerPlayerId): ?array
    {
        $stack = array_values((array) ($state['action_stack'] ?? []));
        $top = $stack === [] ? null : $stack[array_key_last($stack)];
        if (! is_array($top)
            || ($state['response_window']['status'] ?? null) !== 'open'
            || (string) ($state['response_window']['opened_for_stack_id'] ?? '') !== (string) ($top['stack_id'] ?? '')
            || ! in_array((string) ($top['kind'] ?? ''), ['play_card', 'response_card'], true)
            || (string) ($top['controller_player_id'] ?? '') === $viewerPlayerId
            || ! str_contains(self::normalize((string) ($top['card_type'] ?? '')), 'talisman')) {
            return null;
        }

        return $top;
    }

    /** @param  array<string, mixed>  $copied */
    public function copiedSlug(array $copied): ?string
    {
        $slug = (string) ($copied['copied_master_slug'] ?? $copied['master_slug'] ?? '');

        return $slug === '' ? null : $slug;
    }

    /**
     * Definiciones de respuesta del Talismán copiado, como respuestas de Legado.
     *
     * @param  array<string, mixed>  $copied
     * @return array<int, array<string, mixed>>
     */
    public function responseDefinitions(array $copied, string $copierLabel): array
    {
        $slug = $this->copiedSlug($copied);
        $copiedName = (string) ($copied['copied_name'] ?? $copied['name'] ?? $copied['public_label'] ?? 'el Talismán');
        $handDefinitions = array_values(array_filter(
            $this->responses->responseActionsFor($slug),
            fn (array $definition): bool => in_array('hand', (array) ($definition['source_zones'] ?? []), true)
                && ($definition['hand_ability'] ?? false) !== true,
        ));
        // Jugado como respuesta: sólo la definición que usó (la de otro Legado sin su prefijo).
        $usedId = (string) preg_replace('/^'.preg_quote(self::COPY_ID_PREFIX, '/').'/', '', (string) ($copied['response_action_id'] ?? ''));
        if (in_array($usedId, array_map(fn (array $definition): string => (string) ($definition['id'] ?? ''), $handDefinitions), true)) {
            $handDefinitions = array_values(array_filter($handDefinitions, fn (array $definition): bool => (string) ($definition['id'] ?? '') === $usedId));
        }
        $definitions = [];
        foreach ($handDefinitions as $definition) {
            $copy = array_diff_key($definition, array_flip(self::RESPONSE_KEYS_NOT_COPIED));
            $copy['requirements'] = array_values(array_diff(
                (array) ($definition['requirements'] ?? []),
                self::RESPONSE_REQUIREMENTS_NOT_COPIED,
            ));
            $copy = $this->withChosenModes($copy, $copied);
            if ($copy === null) {
                continue;
            }
            $definitions[] = array_merge($copy, $this->copyFields($slug, $copiedName, $copierLabel, (string) ($definition['id'] ?? ''), (string) ($definition['label'] ?? ''), (array) ($definition['source'] ?? [])), [
                'source_zones' => ['hand'],
                'source_disposition' => 'cemetery',
            ]);
        }

        return $definitions;
    }

    /**
     * Entrada de jugada normal del Talismán copiado, como jugada de Legado.
     * Sólo si no tiene definiciones de respuesta (éstas ya traen el efecto completo:
     * Necromancia, Morir de Pie y Sacrificio de Nanna declaran todos sus modos ahí).
     *
     * @param  array<string, mixed>  $copied
     * @return array<string, mixed>|null
     */
    public function playEntry(array $copied, string $copierLabel): ?array
    {
        if ($this->responseDefinitions($copied, $copierLabel) !== []) {
            return null;
        }
        $slug = $this->copiedSlug($copied);
        $entry = $this->plays->playFor($slug);
        if ($entry === null || in_array((string) ($entry['effect'] ?? ''), [self::EFFECT, 'play_ally', 'play_totem', 'attach_weapon'], true)) {
            return null;
        }
        $copiedName = (string) ($copied['copied_name'] ?? $copied['name'] ?? $copied['public_label'] ?? 'el Talismán');
        $copy = $this->withChosenModes(array_diff_key($entry, array_flip(self::PLAY_KEYS_NOT_COPIED)), $copied);
        if ($copy === null) {
            return null;
        }

        return array_merge(
            $copy,
            $this->copyFields($slug, $copiedName, $copierLabel, (string) ($entry['id'] ?? ''), (string) ($entry['label'] ?? ''), (array) ($entry['source'] ?? [])),
            ['resolution_destination' => 'cemetery'],
        );
    }

    /**
     * Deja sólo los modos elegidos para el Talismán copiado, todos obligatorios.
     * Null si esta definición no tiene alguno de ellos.
     *
     * @param  array<string, mixed>  $definition
     * @param  array<string, mixed>  $copied
     * @return array<string, mixed>|null
     */
    private function withChosenModes(array $definition, array $copied): ?array
    {
        $modes = (array) ($definition['modes'] ?? []);
        $chosen = array_values(array_unique(array_map('strval', (array) (($copied['response_modes'] ?? []) ?: ($copied['play_modes'] ?? [])))));
        $inferred = false;
        if ($chosen === [] && ($copied['kind'] ?? null) === 'play_card') {
            // Sacrificio de Nanna en Vigilia: su jugada normal es uno de sus modos (Destruir).
            $chosen = array_filter([(string) ($this->plays->playFor($this->copiedSlug($copied))['effect'] ?? '')]);
            $inferred = true;
        }
        if ($modes === [] || $chosen === []) {
            return $definition;
        }
        if (array_diff($chosen, array_keys($modes)) !== []) {
            return $inferred ? $definition : null;
        }
        $definition['modes'] = array_intersect_key($modes, array_flip($chosen));
        $definition['modes_minimum'] = count($chosen);
        $definition['modes_maximum'] = count($chosen);
        // Cada modo copiado es obligatorio: sin Objetivo legal para uno, no se ofrece (DAR FX 6.4).
        $definition['required_mode_groups'] = array_map(fn (string $mode): array => [$mode], $chosen);
        $definition['copied_modes'] = $chosen;

        return $definition;
    }

    /**
     * @param  array<string, mixed>  $source
     * @return array<string, mixed>
     */
    private function copyFields(?string $slug, string $copiedName, string $copierLabel, string $id, string $label, array $source): array
    {
        return [
            'id' => self::COPY_ID_PREFIX.$id,
            'label' => 'Copiar '.$copiedName.': '.$label,
            'copied_master_slug' => $slug,
            'copied_name' => $copiedName,
            'source' => array_merge($source, [
                'card_text' => $copierLabel.' (copia de '.$copiedName."):\n".(string) ($source['card_text'] ?? ''),
            ]),
        ];
    }

    private static function normalize(string $value): string
    {
        return mb_strtolower(strtr($value, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'Á' => 'a', 'É' => 'e', 'Í' => 'i', 'Ó' => 'o', 'Ú' => 'u']));
    }
}
