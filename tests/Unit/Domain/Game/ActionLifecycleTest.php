<?php

namespace Tests\Unit\Domain\Game;

use App\Domain\Game\Rules\ActionLifecycle;
use App\Domain\Game\Rules\MatchTimerProfile;
use App\Domain\Game\Rules\PhaseClockLedger;
use App\Domain\Game\Rules\ResponseWindowPolicy;
use DomainException;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\TestCase;

final class ActionLifecycleTest extends TestCase
{
    private ActionLifecycle $lifecycle;

    public function test_new_response_opportunities_allow_forty_seconds(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-10-17T12:00:00+00:00'));
        try {
            $state = $this->lifecycle->open($this->state(), $this->item('base'), 'player-2', ResponseWindowPolicy::normalResponse());
            self::assertSame(now()->addSeconds(40)->toIso8601String(), $state['response_window']['deadline']);
            Carbon::setTestNow(now()->addSeconds(5));
            $state = $this->lifecycle->respond($state, $this->item('response'), 'player-1');
            self::assertSame(now()->addSeconds(40)->toIso8601String(), $state['response_window']['deadline']);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_match_timer_profile_shortens_response_window_and_priority_caps(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-10-17T12:00:00+00:00'));
        try {
            $profile = MatchTimerProfile::normalize(['response_seconds' => 15, 'priority_interaction_cap_ms' => 20000, 'unknown' => 5, 'combat_priority_seconds' => 2]);
            self::assertSame(['response_seconds' => 15, 'priority_interaction_cap_ms' => 20000], $profile);
            $state = $this->state() + [MatchTimerProfile::KEY => $profile];
            $state = $this->lifecycle->open($state, $this->item('base'), 'player-2', ResponseWindowPolicy::normalResponse());
            self::assertSame(now()->addSeconds(15)->toIso8601String(), $state['response_window']['deadline']);
            Carbon::setTestNow(now()->addSeconds(5));
            $state = $this->lifecycle->respond($state, $this->item('response'), 'player-1');
            self::assertSame(now()->addSeconds(15)->toIso8601String(), $state['response_window']['deadline']);

            $ledger = PhaseClockLedger::forSignature(null, 'response_window|x', $state);
            self::assertSame(20000, $ledger['priority_interaction_cap_ms']);
            self::assertArrayNotHasKey('priority_interaction_cap_ms', PhaseClockLedger::forSignature(null, 'response_window|x', $this->state()));
        } finally {
            Carbon::setTestNow();
        }
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->lifecycle = new ActionLifecycle;
    }

    public function test_opening_an_action_gives_first_response_to_the_opponent(): void
    {
        $state = $this->lifecycle->open(
            $this->state(),
            $this->item('base'),
            'player-2',
            ResponseWindowPolicy::normalResponse(),
        );

        $this->assertSame('open', $state['response_window']['status']);
        $this->assertSame('player-2', $state['priority_player_id']);
        $this->assertSame(ActionLifecycle::STAGE_D_RESPONSES, $state['action_stack'][0]['stage']);
        $this->assertSame('base', $state['action_stack'][0]['stack_id']);
        $this->assertSame('unverified', $state['response_window']['policy']['status']);
        $this->assertNotEmpty($state['response_window']['deadline']);
    }

    public function test_opponents_pass_resolves_a_normal_response_window(): void
    {
        $state = $this->openLegacy();
        $result = $this->lifecycle->pass($state, 'player-2', 'player-1');

        $this->assertSame('resolve_chain', $result['decision']);
        $this->assertSame(1, $result['state']['response_window']['consecutive_passes']);
        $this->assertNull($result['state']['priority_player_id']);
    }

    public function test_talisman_war_explicitly_closes_after_two_consecutive_passes(): void
    {
        $state = $this->lifecycle->open(
            $this->state(),
            $this->item('base'),
            'player-2',
            ResponseWindowPolicy::talismanWar(),
        );
        $first = $this->lifecycle->pass($state, 'player-2', 'player-1');
        $second = $this->lifecycle->pass($first['state'], 'player-1', 'player-2');

        $this->assertSame('resolve_chain', $second['decision']);
        $this->assertSame('resolving', $second['state']['response_window']['status']);
        $this->assertNull($second['state']['priority_player_id']);
    }

    public function test_response_resets_passes_and_is_popped_before_base_action(): void
    {
        $state = $this->openLegacy();
        $responded = $this->lifecycle->respond(
            $state,
            $this->item('response'),
            'player-1',
        );

        $this->assertSame(0, $responded['response_window']['consecutive_passes']);
        $this->assertSame('player-1', $responded['priority_player_id']);

        $firstPop = $this->lifecycle->pop($responded);
        $secondPop = $this->lifecycle->pop($firstPop['state']);

        $this->assertSame('response', $firstPop['item']['stack_id']);
        $this->assertSame('base', $secondPop['item']['stack_id']);
    }

    public function test_normal_response_during_talisman_war_suspends_and_resumes_combat_priority(): void
    {
        $state = array_merge($this->state(), [
            'phase_code' => 'batalla_mitologica',
            'step_code' => 'guerra_talismanes',
            'priority_player_id' => 'defender',
            'combat_priority_window' => [
                'status' => 'open',
                'holder_player_id' => 'defender',
                'consecutive_passes' => 1,
                'last_pass_player_id' => 'attacker',
                'policy' => ResponseWindowPolicy::talismanWar()->snapshot(),
            ],
        ]);

        $opened = $this->lifecycle->open(
            $state,
            array_merge($this->item('war-action'), ['controller_player_id' => 'defender']),
            'attacker',
            ResponseWindowPolicy::normalResponse(),
        );

        $this->assertSame('suspended', $opened['combat_priority_window']['status']);
        $this->assertSame(0, $opened['combat_priority_window']['consecutive_passes']);
        $this->assertSame('attacker', $opened['response_window']['holder_player_id']);

        $passed = $this->lifecycle->pass($opened, 'attacker', 'defender');
        $closed = $this->lifecycle->close($passed['state'], 'defender');

        $this->assertSame('open', $closed['combat_priority_window']['status']);
        $this->assertSame('attacker', $closed['combat_priority_window']['holder_player_id']);
        $this->assertSame('attacker', $closed['priority_player_id']);
        $this->assertSame(0, $closed['combat_priority_window']['consecutive_passes']);
        $this->assertArrayNotHasKey('resume_holder_player_id', $closed['combat_priority_window']);
    }

    public function test_resolving_an_action_refreshes_the_timed_phase_opportunity(): void
    {
        $state = array_merge($this->state(), [
            'phase_code' => 'agrupacion',
            'grouping_phase_window' => [
                'status' => 'open',
                'opened_at' => now()->subMinute()->toIso8601String(),
                'deadline' => now()->subSecond()->toIso8601String(),
                'scope' => 'both_players',
            ],
        ]);

        $opened = $this->lifecycle->open(
            $state,
            $this->item('grouping-action'),
            'player-2',
            ResponseWindowPolicy::normalResponse(),
        );
        $this->assertSame('suspended', $opened['grouping_phase_window']['status']);
        $passed = $this->lifecycle->pass($opened, 'player-2', 'player-1');
        $closed = $this->lifecycle->close($passed['state'], 'player-1');

        $this->assertGreaterThan(now(), Carbon::parse(
            $closed['grouping_phase_window']['deadline'],
        ));
    }

    public function test_player_without_priority_cannot_pass(): void
    {
        $state = $this->openLegacy();

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('PRIORITY_NOT_HELD');

        $this->lifecycle->pass($state, 'player-1', 'player-2');
    }

    public function test_a_second_base_action_cannot_open_while_window_is_open(): void
    {
        $state = $this->openLegacy();

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('RESPONSE_WINDOW_ALREADY_OPEN');

        $this->lifecycle->open(
            $state,
            $this->item('second'),
            'player-1',
            ResponseWindowPolicy::normalResponse(),
        );
    }

    public function test_tampered_policy_snapshot_is_rejected_before_priority_changes(): void
    {
        $state = $this->lifecycle->open(
            $this->state(),
            $this->item('base'),
            'player-2',
            ResponseWindowPolicy::normalResponse(),
        );
        $state['response_window']['policy']['passes_to_resolve'] = 2;

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('RESPONSE_WINDOW_POLICY_MISMATCH');

        $this->lifecycle->pass($state, 'player-2', 'player-1');
    }

    /** @return array<string, mixed> */
    private function openLegacy(): array
    {
        return $this->lifecycle->open(
            $this->state(),
            $this->item('base'),
            'player-2',
            ResponseWindowPolicy::normalResponse(),
        );
    }

    /** @return array<string, mixed> */
    private function state(): array
    {
        return [
            'state_version' => 1,
            'active_player_id' => 'player-1',
            'priority_player_id' => 'player-1',
            'action_stack' => [],
            'response_window' => null,
        ];
    }

    /** @return array<string, mixed> */
    private function item(string $id): array
    {
        return [
            'stack_id' => $id,
            'kind' => 'play_card',
            'controller_player_id' => 'player-1',
            'source_instance_id' => 'card-'.$id,
            'source_zone' => 'hand',
            'destination' => 'defense_line',
            'public_label' => 'Carta '.$id,
        ];
    }
}
