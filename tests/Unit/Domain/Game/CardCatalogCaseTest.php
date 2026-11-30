<?php

namespace Tests\Unit\Domain\Game;

use App\Domain\Game\Rules\CardAbilityCatalog;
use App\Domain\Game\Rules\CardContinuousEffectCatalog;
use App\Domain\Game\Rules\CardPlayCatalog;
use App\Domain\Game\Rules\CardResponseCatalog;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

final class CardCatalogCaseTest extends TestCase
{
    public function test_all_catalog_entries_and_aliases_accept_uppercase_and_lowercase_slugs(): void
    {
        foreach ([
            [new CardPlayCatalog, 'PLAYS', 'playFor'],
            [new CardAbilityCatalog, 'ABILITIES', 'abilitiesFor'],
            [new CardContinuousEffectCatalog, 'EFFECTS', 'profile'],
            [new CardResponseCatalog, 'RESPONSES', 'responseActionsFor'],
            [new CardResponseCatalog, 'PROFILES', 'profileFor'],
        ] as [$catalog, $constant, $method]) {
            $reflection = new ReflectionClass($catalog);
            $entries = $reflection->getConstant($constant);
            $aliases = $reflection->getConstant('SLUG_ALIASES');
            foreach (array_unique([...array_keys($entries), ...array_keys($aliases)]) as $slug) {
                $expected = $catalog->$method($slug);
                if (array_key_exists($slug, $entries)) {
                    self::assertNotEmpty($expected, $catalog::class.' '.$slug);
                }
                self::assertSame($expected, $catalog->$method(mb_strtolower($slug)), $slug);
                self::assertSame($expected, $catalog->$method(mb_strtoupper($slug)), $slug);
            }
        }
    }
}
