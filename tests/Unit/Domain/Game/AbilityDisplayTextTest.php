<?php

namespace Tests\Unit\Domain\Game;

use App\Domain\Game\Rules\AbilityDisplayText;
use App\Domain\Game\Rules\CardAbilityCatalog;
use App\Domain\Game\Rules\CardDamageTriggerCatalog;
use PHPUnit\Framework\TestCase;
use ReflectionClassConstant;

/**
 * Al responder a UNA habilidad se muestra sólo su cláusula, no el texto
 * completo de una carta con varias habilidades.
 */
final class AbilityDisplayTextTest extends TestCase
{
    public function test_the_clause_wins_over_the_full_card_text_and_the_printed_fallback(): void
    {
        $source = ['card_text' => 'Primera. Segunda.', 'ability_text' => 'Segunda.'];

        self::assertSame('Segunda.', AbilityDisplayText::for($source, 'Texto impreso'));
        self::assertSame('Primera. Segunda.', AbilityDisplayText::for(['card_text' => 'Primera. Segunda.'], 'Texto impreso'));
        self::assertSame('Texto impreso', AbilityDisplayText::for(['card_text' => '  '], 'Texto impreso'));
        self::assertNull(AbilityDisplayText::for([]));
    }

    public function test_every_declared_clause_is_a_literal_part_of_its_entrys_card_text(): void
    {
        $checked = 0;
        foreach ([
            [CardAbilityCatalog::class, 'ABILITIES'],
            [CardDamageTriggerCatalog::class, 'TRIGGERS'],
        ] as [$class, $constant]) {
            foreach ((new ReflectionClassConstant($class, $constant))->getValue() as $slug => $entries) {
                $entries = isset($entries['source']) ? [$entries] : $entries;
                foreach ($entries as $entry) {
                    $clause = $entry['source']['ability_text'] ?? null;
                    if ($clause === null) {
                        continue;
                    }
                    $checked++;
                    self::assertStringContainsString(
                        $this->flatten($clause),
                        $this->flatten((string) $entry['source']['card_text']),
                        "$slug: ability_text debe ser un fragmento literal de card_text",
                    );
                }
            }
        }
        self::assertGreaterThanOrEqual(6, $checked);
    }

    public function test_every_declared_clause_in_the_fx_effect_pack_is_a_literal_part_of_its_card_text(): void
    {
        $checked = 0;
        // Sólo la última versión de cada `effect_key`: las anteriores son historia inmutable
        // (su hash ya está importado) y se corrigen con un `-vN+1`, como Erc v2 (ADR-2136).
        $latest = [];
        foreach (glob(dirname(__DIR__, 4).'/resources/game-effects/furia-extendido-v1/*.json') ?: [] as $file) {
            $definition = json_decode((string) file_get_contents($file), true) ?? [];
            $key = (string) ($definition['effect_key'] ?? $file);
            if (! isset($latest[$key]) || (int) ($definition['version'] ?? 0) > (int) ($latest[$key][1]['version'] ?? 0)) {
                $latest[$key] = [$file, $definition];
            }
        }
        foreach ($latest as [$file, $definition]) {
            $source = $definition['source'] ?? [];
            if (! isset($source['ability_text'])) {
                continue;
            }
            $checked++;
            self::assertStringContainsString(
                $this->flatten($source['ability_text']),
                $this->flatten((string) $source['card_text']),
                basename($file).': ability_text debe ser un fragmento literal de card_text',
            );
        }
        self::assertGreaterThanOrEqual(7, $checked);
    }

    private function flatten(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }
}
