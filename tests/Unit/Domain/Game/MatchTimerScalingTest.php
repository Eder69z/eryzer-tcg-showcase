<?php

namespace Tests\Unit\Domain\Game;

use App\Domain\Game\Rules\CatalogCastleSearchChoice;
use App\Domain\Game\Rules\MatchTimerProfile;
use PHPUnit\Framework\TestCase;

/** Plazos escalados (ADR-2500, Eder 29-11-2026). */
final class MatchTimerScalingTest extends TestCase
{
    private const SCALING = [MatchTimerProfile::SCALING_KEY => 1];

    public function test_scaled_adds_per_unit_up_to_the_cap(): void
    {
        $this->assertSame(30, MatchTimerProfile::scaled(self::SCALING, 'response_seconds', 40, 1));
        $this->assertSame(40, MatchTimerProfile::scaled(self::SCALING, 'response_seconds', 40, 2));
        $this->assertSame(60, MatchTimerProfile::scaled(self::SCALING, 'response_seconds', 40, 9));
        $this->assertSame(25, MatchTimerProfile::scaled(self::SCALING, 'hand_limit_discard_seconds', 35, 1));
        $this->assertSame(45, MatchTimerProfile::scaled(self::SCALING, 'hand_limit_discard_seconds', 35, 9));
        $this->assertSame(26, MatchTimerProfile::scaled(self::SCALING, 'block_declaration_seconds', 45, 2));
        $this->assertSame(60, MatchTimerProfile::scaled(self::SCALING, 'vigil_action_seconds', 90, 0));
        $this->assertSame(15, MatchTimerProfile::scaled(self::SCALING, 'final_phase_action_seconds', 30, 0));
    }

    public function test_matches_without_the_mark_keep_the_fixed_timer(): void
    {
        $this->assertSame(40, MatchTimerProfile::scaled([], 'response_seconds', 40, 3));
    }

    public function test_a_tournament_profile_fixes_the_timer(): void
    {
        $state = self::SCALING + [MatchTimerProfile::KEY => ['response_seconds' => 15]];

        $this->assertSame(15, MatchTimerProfile::scaled($state, 'response_seconds', 40, 4));
    }

    public function test_castle_search_scales_a_freshly_opened_fixed_deadline_once(): void
    {
        $now = 1_800_000_000;
        $state = self::SCALING + [CatalogCastleSearchChoice::KEY => [
            'deadline' => gmdate('Y-m-d\TH:i:s\+00:00', $now + 60),
            'candidate_instance_ids' => ['a', 'b', 'c', 'd', 'e'],
        ]];

        $scaled = MatchTimerProfile::scaleCastleSearch($state, 60, $now);
        $this->assertSame(gmdate('Y-m-d\TH:i:s\+00:00', $now + 30), $scaled[CatalogCastleSearchChoice::KEY]['deadline']);
        // Guardado otra vez más tarde: no vuelve a correr.
        $this->assertSame($scaled, MatchTimerProfile::scaleCastleSearch($scaled, 60, $now + 30));
    }

    public function test_a_whole_castle_search_scales_with_the_cards_in_the_castle(): void
    {
        // Katana (MCH-ANJ9P8F): `show_all_cards` sin lista de candidatas daba 20 s.
        $now = 1_800_000_000;
        $state = self::SCALING + [CatalogCastleSearchChoice::KEY => [
            'deadline' => gmdate('Y-m-d\TH:i:s\+00:00', $now + 60),
            'show_all_cards' => true,
            'castle_owner_player_id' => '7',
        ]];

        $scaled = MatchTimerProfile::scaleCastleSearch($state, 60, $now, fn (array $state): int => $state[CatalogCastleSearchChoice::KEY]['castle_owner_player_id'] === '7' ? 28 : 0);
        $this->assertSame(gmdate('Y-m-d\TH:i:s\+00:00', $now + 76), $scaled[CatalogCastleSearchChoice::KEY]['deadline']);
    }

    public function test_castle_search_keeps_an_ability_specific_deadline(): void
    {
        $now = 1_800_000_000;
        $state = self::SCALING + [CatalogCastleSearchChoice::KEY => [
            'deadline' => gmdate('Y-m-d\TH:i:s\+00:00', $now + 15),
            'candidate_instance_ids' => ['a'],
        ]];

        $this->assertSame($state, MatchTimerProfile::scaleCastleSearch($state, 60, $now));
    }
}
