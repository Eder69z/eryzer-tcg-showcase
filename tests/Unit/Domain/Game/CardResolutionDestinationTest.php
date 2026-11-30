<?php

namespace Tests\Unit\Domain\Game;

use App\Domain\Game\Rules\CardResolutionDestination;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CardResolutionDestinationTest extends TestCase
{
    private CardResolutionDestination $destinations;

    protected function setUp(): void
    {
        parent::setUp();
        $this->destinations = new CardResolutionDestination;
    }

    #[DataProvider('defaultDestinations')]
    public function test_resolves_default_destination_by_card_type(string $type, string $expected): void
    {
        self::assertSame($expected, $this->destinations->forPlayedCard($type));
    }

    public static function defaultDestinations(): array
    {
        return [
            'gold' => ['Oro', 'gold_reserve'],
            'ally' => ['Aliado', 'defense_line'],
            'totem accented' => ['Tótem', 'support_line'],
            'totem plain' => ['Totem', 'support_line'],
            'talisman accented' => ['Talismán', 'cemetery'],
            'talisman plain' => ['Talisman', 'cemetery'],
        ];
    }

    public function test_explicit_rule_destination_overrides_type_default(): void
    {
        self::assertSame(
            'banishment',
            $this->destinations->forPlayedCard('Aliado', 'banishment'),
        );
        self::assertSame(
            'castle',
            $this->destinations->forPlayedCard('Talismán', 'castle'),
        );
    }

    public function test_weapon_requires_a_specific_bearer_flow(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Weapon play requires a valid bearer.');

        $this->destinations->forPlayedCard('Arma');
    }

    public function test_unknown_type_is_rejected_instead_of_being_sent_to_defense(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown card type destination.');

        $this->destinations->forPlayedCard('Tipo desconocido');
    }

    public function test_rejects_an_unknown_explicit_zone(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unsupported explicit card destination.');

        $this->destinations->forPlayedCard('Aliado', 'void');
    }

    #[DataProvider('zoneVisibility')]
    public function test_reports_zone_visibility(string $zone, bool $public): void
    {
        self::assertSame($public, $this->destinations->isPublic($zone));
    }

    public static function zoneVisibility(): array
    {
        return [
            'castle private' => ['castle', false],
            'hand private' => ['hand', false],
            'gold public' => ['gold_reserve', true],
            'defense public' => ['defense_line', true],
            'attack public' => ['attack_line', true],
            'cemetery public' => ['cemetery', true],
            'banishment public' => ['banishment', true],
        ];
    }
}
