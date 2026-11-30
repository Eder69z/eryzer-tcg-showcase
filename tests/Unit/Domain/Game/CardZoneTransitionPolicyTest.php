<?php

namespace Tests\Unit\Domain\Game;

use App\Domain\Game\Rules\CardZoneTransitionPolicy;
use DomainException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CardZoneTransitionPolicyTest extends TestCase
{
    public function test_indesterrable_in_play_cannot_be_banished_by_an_effect(): void
    {
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('CARD_IS_UNBANISHABLE');

        (new CardZoneTransitionPolicy)->assertEffectMoveAllowed(
            'defense_line',
            'banishment',
            ['Indesterrable'],
        );
    }

    public function test_indesterrable_does_not_apply_outside_play_or_to_other_destinations(): void
    {
        $policy = new CardZoneTransitionPolicy;
        $policy->assertEffectMoveAllowed('hand', 'banishment', ['indesterrable']);
        $policy->assertEffectMoveAllowed('defense_line', 'cemetery', ['indesterrable']);

        self::assertTrue(true);
    }

    /** @return array<string, array{0:string}> */
    public static function exitsFromPlay(): array
    {
        return [
            'destruir' => ['cemetery'], 'desterrar' => ['banishment'],
            'barajar' => ['castle'], 'subir' => ['hand'],
        ];
    }

    #[DataProvider('exitsFromPlay')]
    public function test_cannot_leave_play_blocks_every_exit_from_play(string $destination): void
    {
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('CARD_CANNOT_LEAVE_PLAY');

        (new CardZoneTransitionPolicy)->assertEffectMoveAllowed(
            'defense_line', $destination, ['cannot_leave_play'],
        );
    }

    public function test_cannot_leave_play_allows_moving_between_play_zones_and_outside_play(): void
    {
        $policy = new CardZoneTransitionPolicy;
        $policy->assertEffectMoveAllowed('defense_line', 'attack_line', ['cannot_leave_play']);
        $policy->assertEffectMoveAllowed('paid_gold', 'gold_reserve', ['cannot_leave_play']);
        $policy->assertEffectMoveAllowed('cemetery', 'banishment', ['cannot_leave_play']);

        self::assertTrue(true);
    }

    public function test_cannot_be_shuffled_blocks_an_effect_move_from_play_to_castle(): void
    {
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('CARD_CANNOT_BE_SHUFFLED');

        (new CardZoneTransitionPolicy)->assertEffectMoveAllowed(
            'defense_line', 'castle', ['cannot_be_shuffled'],
        );
    }
}
