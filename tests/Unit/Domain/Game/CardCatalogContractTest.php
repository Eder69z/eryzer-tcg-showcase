<?php

namespace Tests\Unit\Domain\Game;

use App\Domain\Game\Rules\CardAbilityCatalog;
use App\Domain\Game\Rules\CardContinuousEffectCatalog;
use App\Domain\Game\Rules\CardPlayCatalog;
use App\Domain\Game\Rules\CardResponseCatalog;
use PHPUnit\Framework\TestCase;
use ReflectionClassConstant;

/**
 * Invariantes que atraviesan TODAS las cartas automatizadas de los cuatro catálogos
 * (jugada, habilidad, respuesta, efectos continuos). Cada una nace de un fallo real que
 * un test por carta no podía ver: una respuesta que no podía responder a una habilidad de
 * catálogo (Necromancia, Morir de Pie y Sacrificio de Nanna), alias que apuntan a una
 * carta que ya no existe, modos de una elección que el motor nunca marca como legales...
 */
final class CardCatalogContractTest extends TestCase
{
    /** @return array<string, mixed> */
    private static function constant(string $class, string $name): array
    {
        return (new ReflectionClassConstant($class, $name))->getValue();
    }

    /** @return array<string, array<int, array<string, mixed>>> las habilidades de cada carta, siempre como lista */
    private static function abilities(): array
    {
        $abilities = [];
        foreach (self::constant(CardAbilityCatalog::class, 'ABILITIES') as $slug => $entry) {
            $abilities[$slug] = array_is_list($entry) ? $entry : [$entry];
        }

        return $abilities;
    }

    /** @return array<string, array<int, array<string, mixed>>> las respuestas de cada carta, siempre como lista */
    private static function responses(): array
    {
        return self::constant(CardResponseCatalog::class, 'RESPONSES');
    }

    public function test_a_response_that_can_target_card_abilities_can_also_target_catalog_abilities(): void
    {
        // Las habilidades de las cartas FX viven en `CardAbilityCatalog` y entran a la pila como
        // `catalog_ability`. Una respuesta que puede responder a "cualquier habilidad" y no las incluye
        // deja a esas cartas sin poder responder a Beelzebub, Katana, Flamel...
        $offenders = [];
        foreach (self::responses() as $slug => $definitions) {
            foreach ($definitions as $definition) {
                $kinds = (array) data_get($definition, 'target.kinds', []);
                if (in_array('card_ability', $kinds, true) && ! in_array('catalog_ability', $kinds, true)) {
                    $offenders[] = $slug.' ('.$definition['id'].')';
                }
            }
        }

        self::assertSame([], $offenders, 'Falta `catalog_ability` en el objetivo de estas respuestas.');
    }

    public function test_every_modal_response_declares_a_consistent_set_of_modes(): void
    {
        foreach (self::responses() as $slug => $definitions) {
            foreach ($definitions as $definition) {
                if (($definition['effect'] ?? null) !== 'modal_choice') {
                    continue;
                }
                $modes = (array) ($definition['modes'] ?? []);
                $minimum = (int) ($definition['modes_minimum'] ?? 1);
                $maximum = (int) ($definition['modes_maximum'] ?? 0);
                self::assertNotSame([], $modes, $slug.': una elección modal sin modos');
                self::assertGreaterThanOrEqual(1, $maximum, $slug);
                self::assertLessThanOrEqual($maximum, $minimum, $slug.': el mínimo supera al máximo');
                self::assertLessThanOrEqual(count($modes), $maximum, $slug.': el máximo supera los modos que hay');
                foreach ($modes as $key => $mode) {
                    self::assertNotSame('', trim((string) ($mode['label'] ?? '')), $slug.': el modo '.$key.' no tiene texto');
                }
            }
        }
    }

    public function test_every_modal_play_declares_a_consistent_set_of_modes(): void
    {
        foreach (self::constant(CardPlayCatalog::class, 'PLAYS') as $slug => $play) {
            if (! ($play['requires_modal_choice'] ?? false)) {
                continue;
            }
            $modes = (array) ($play['modes'] ?? []);
            $minimum = (int) ($play['modes_minimum'] ?? 1);
            $maximum = (int) ($play['modes_maximum'] ?? 0);
            self::assertNotSame([], $modes, $slug);
            // Hijos de Lir: sin elección; cada modo tiene su condición y no hay rango que declarar.
            if (CardPlayCatalog::hasForcedModes($play)) {
                self::assertSame([], array_diff_key((array) $play['modes_forced_by_controlled_ally_count'], $modes), $slug);

                continue;
            }
            self::assertLessThanOrEqual($maximum, $minimum, $slug);
            self::assertLessThanOrEqual(count($modes), $maximum, $slug);
            if (isset($modes['shuffle_cemetery'])) {
                self::assertGreaterThanOrEqual(1, (int) ($play['shuffle_cemetery_minimum'] ?? 0), $slug.': "hasta N" no admite 0');
                self::assertGreaterThanOrEqual((int) $play['shuffle_cemetery_minimum'], (int) ($play['shuffle_cemetery_maximum'] ?? 0), $slug);
            }
        }
    }

    public function test_every_mode_of_a_modal_response_has_a_legality_rule_in_the_eligibility_engine(): void
    {
        // `ImperioResponseEligibility` decide con un `match` qué modos son legales; un modo sin su rama
        // quedaría siempre "no legal" (el diálogo no lo ofrecería jamás).
        $source = (string) file_get_contents(dirname(__DIR__, 4).'/app/Domain/Game/Rules/ImperioResponseEligibility.php');
        foreach (self::responses() as $slug => $definitions) {
            foreach ($definitions as $definition) {
                foreach (array_keys((array) ($definition['modes'] ?? [])) as $mode) {
                    if (($definition['effect'] ?? null) !== 'modal_choice') {
                        continue;
                    }
                    self::assertStringContainsString("'".$mode."'", $source, $slug.': el modo '.$mode.' no tiene regla de legalidad');
                }
            }
        }
    }

    public function test_every_slug_alias_points_to_a_card_the_same_catalog_defines(): void
    {
        $catalogs = [
            CardPlayCatalog::class => 'PLAYS',
            CardAbilityCatalog::class => 'ABILITIES',
            CardContinuousEffectCatalog::class => 'EFFECTS',
        ];
        foreach ($catalogs as $class => $constantName) {
            $entries = self::constant($class, $constantName);
            foreach (self::constant($class, 'SLUG_ALIASES') as $alias => $target) {
                self::assertArrayHasKey($target, $entries, class_basename($class).": el alias '$alias' apunta a '$target', que ya no existe en este catálogo");
                self::assertArrayNotHasKey($alias, $entries, class_basename($class).": '$alias' es alias y también una entrada propia");
            }
        }

        $responses = self::responses();
        $profiles = self::constant(CardResponseCatalog::class, 'PROFILES');
        foreach (self::constant(CardResponseCatalog::class, 'SLUG_ALIASES') as $alias => $target) {
            self::assertTrue(
                array_key_exists($target, $responses) || array_key_exists($target, $profiles),
                "CardResponseCatalog: el alias '$alias' apunta a '$target', que ya no existe",
            );
        }
    }

    public function test_ability_ids_are_unique_and_each_ability_has_a_zone_and_a_window(): void
    {
        $seen = [];
        foreach (self::abilities() as $slug => $abilities) {
            foreach ($abilities as $ability) {
                $id = (string) ($ability['id'] ?? '');
                self::assertNotSame('', $id, $slug);
                self::assertArrayNotHasKey($id, $seen, "id de habilidad repetido: $id (".$slug.' y '.($seen[$id] ?? '').')');
                $seen[$id] = $slug;
                self::assertNotSame([], (array) ($ability['zones'] ?? []), $id.': sin zona desde la que activarse');
                self::assertNotSame('', (string) ($ability['effect'] ?? ''), $id.': sin efecto');
            }
        }
    }

    public function test_every_choice_an_ability_asks_for_is_implemented_by_the_board_client(): void
    {
        // El servidor puede exigir una elección (objetivo, Cementerio, Raza...) y estar perfectamente
        // probado, pero si el tablero no la implementa la carta no se puede activar jugando: Gema de
        // Cronos estuvo así hasta que este test lo detectó. Las condiciones puras (controlar una Raza,
        // un mínimo de Aliados) no piden nada al jugador y no cuentan.
        $client = (string) file_get_contents(dirname(__DIR__, 4).'/resources/views/matches/partials/board-v1-assets.blade.php')
            .(string) file_get_contents(dirname(__DIR__, 4).'/resources/views/matches/partials/board-assist-v2.blade.php');
        $conditionOnly = ['requires_opponent_milled_this_turn', 'requires_controlled_race', 'requires_controlled_race_minimum', 'requires_bearer_race', 'requires_only_controlled_race', 'requires_controlled_allies_minimum', 'requires_controlled_totems_minimum', 'requires_no_controlled_ally_max_cost', 'requires_opponent_attack', 'requires_controlled_card_name', 'requires_playable_cemetery_card', 'requires_controlled_paid_gold', 'requires_controlled_allies_minimum_cost', 'requires_controlled_regroupable_card', 'requires_attack_line_single_race', 'requires_attack_line_sole_ally', 'requires_self_dealt_damage_this_turn', 'requires_own_cemetery_banished_allies_this_turn', 'requires_opponent_controls_more_allies', 'requires_bearer_removed_opponent_ally_this_turn', 'requires_own_cemetery_cards'];

        $missing = [];
        foreach (self::abilities() as $abilities) {
            foreach ($abilities as $ability) {
                foreach ($ability as $key => $value) {
                    if (! str_starts_with((string) $key, 'requires_') || ! $value || in_array($key, $conditionOnly, true)) {
                        continue;
                    }
                    if (! str_contains($client, (string) $key)) {
                        $missing[] = $ability['id'].' → '.$key;
                    }
                }
            }
        }

        self::assertSame([], $missing, 'El tablero no implementa estas elecciones: la habilidad no podría activarse desde la partida.');
    }

    public function test_a_gold_cost_is_always_a_positive_whole_number(): void
    {
        foreach (self::abilities() as $abilities) {
            foreach ($abilities as $ability) {
                if (array_key_exists('gold_cost', $ability)) {
                    self::assertIsInt($ability['gold_cost'], $ability['id']);
                    self::assertGreaterThanOrEqual(1, $ability['gold_cost'], $ability['id'].': un coste de Oro declarado debe ser mayor a cero');
                }
            }
        }
    }

    public function test_every_automated_entry_cites_its_dar_source(): void
    {
        // AGENTS.md: "Citar documento, revisión y página".
        $offenders = [];
        $check = function (string $label, array $entry) use (&$offenders): void {
            $source = (array) ($entry['source'] ?? []);
            // Carta sin DAR publicado (promo): la fuente es un ruling de Eder documentado en `ruling_note`.
            if (($source['dar_document'] ?? null) === null) {
                if (trim((string) ($source['ruling_note'] ?? '')) === '') {
                    $offenders[] = "$label: sin DAR ni ruling_note que lo justifique";
                }

                return;
            }
            foreach (['dar_document', 'dar_revision'] as $field) {
                if (trim((string) ($source[$field] ?? '')) === '') {
                    $offenders[] = "$label: falta source.$field";
                }
            }
            if ((array) ($source['dar_pages'] ?? []) === []) {
                $offenders[] = "$label: falta source.dar_pages";
            }
        };
        foreach (self::constant(CardPlayCatalog::class, 'PLAYS') as $slug => $play) {
            $check('jugada '.$slug, $play);
        }
        foreach (self::abilities() as $slug => $abilities) {
            foreach ($abilities as $ability) {
                $check('habilidad '.$ability['id'], $ability);
            }
        }
        foreach (self::responses() as $slug => $definitions) {
            foreach ($definitions as $definition) {
                $check('respuesta '.$definition['id'], $definition);
            }
        }

        self::assertSame([], $offenders);
    }
}
