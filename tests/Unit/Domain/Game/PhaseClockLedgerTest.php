<?php

namespace Tests\Unit\Domain\Game;

use App\Domain\Game\Rules\PhaseClockLedger;
use App\Domain\Game\Rules\TimedPhaseWindows;
use PHPUnit\Framework\TestCase;

final class PhaseClockLedgerTest extends TestCase
{
    public function test_a_server_hold_adds_exactly_its_duration_and_is_uncapped(): void
    {
        $ledger = PhaseClockLedger::blank('sig');
        $ledger = PhaseClockLedger::observeHold($ledger, true, 1_000);

        self::assertTrue(PhaseClockLedger::isHeld($ledger, 5_000));
        self::assertSame(4_000, PhaseClockLedger::extraMs($ledger, 5_000), 'la retención en curso ya cuenta');

        $ledger = PhaseClockLedger::observeHold($ledger, false, 200_000);
        self::assertFalse(PhaseClockLedger::isHeld($ledger, 200_000));
        self::assertSame(199_000, PhaseClockLedger::extraMs($ledger, 300_000), 'sin tope, y deja de crecer al soltarse');
    }

    public function test_repeating_the_same_hold_observation_changes_nothing(): void
    {
        $held = PhaseClockLedger::observeHold(PhaseClockLedger::blank('sig'), true, 1_000);

        self::assertSame($held, PhaseClockLedger::observeHold($held, true, 9_000));
        self::assertSame(PhaseClockLedger::blank('sig'), PhaseClockLedger::observeHold(PhaseClockLedger::blank('sig'), false, 9_000));
    }

    public function test_a_ledger_from_another_window_opening_is_discarded(): void
    {
        $held = PhaseClockLedger::observeHold(PhaseClockLedger::blank('old'), true, 1_000);

        self::assertSame(PhaseClockLedger::blank('new'), PhaseClockLedger::forSignature($held, 'new'));
        self::assertSame(PhaseClockLedger::blank('new'), PhaseClockLedger::forSignature(null, 'new'));
    }

    public function test_a_lease_counts_while_renewed_and_stops_at_its_horizon_when_abandoned(): void
    {
        $ledger = PhaseClockLedger::observeLease(PhaseClockLedger::blank('sig'), true, 0);
        self::assertSame(3_000, PhaseClockLedger::extraMs($ledger, 3_000));
        self::assertTrue(PhaseClockLedger::isHeld($ledger, 3_000));

        // Nadie renovó ni cerró (pestaña cerrada): sólo cuenta hasta el horizonte.
        self::assertSame(PhaseClockLedger::LEASE_HORIZON_MS, PhaseClockLedger::extraMs($ledger, 600_000));
        self::assertFalse(PhaseClockLedger::isHeld($ledger, 600_000));
    }

    public function test_closing_the_lease_banks_its_time(): void
    {
        $ledger = PhaseClockLedger::observeLease(PhaseClockLedger::blank('sig'), true, 0);
        $ledger = PhaseClockLedger::observeLease($ledger, true, 5_000);
        $ledger = PhaseClockLedger::observeLease($ledger, false, 8_000);

        self::assertSame(8_000, PhaseClockLedger::extraMs($ledger, 100_000));
        self::assertFalse(PhaseClockLedger::isHeld($ledger, 8_000));
    }

    public function test_one_interaction_cannot_hold_the_clock_beyond_its_own_cap(): void
    {
        $ledger = PhaseClockLedger::blank('sig');
        $now = 0;
        // Un mismo diálogo abierto y renovado cada 5 s durante 2 minutos.
        for ($i = 0; $i < 24; $i++) {
            $ledger = PhaseClockLedger::observeLease($ledger, true, $now) ?? $ledger;
            $now += 5_000;
        }

        self::assertSame(PhaseClockLedger::INTERACTION_CAP_MS, PhaseClockLedger::extraMs($ledger, $now));
        self::assertFalse(PhaseClockLedger::isHeld($ledger, $now), 'agotado el sub-temporizador el reloj original reanuda');
        self::assertSame(0, PhaseClockLedger::leaseRemainingMs($ledger, $now));
    }

    public function test_closing_the_dialog_restarts_the_sub_timer_for_the_next_interaction(): void
    {
        $ledger = PhaseClockLedger::observeLease(PhaseClockLedger::blank('sig'), true, 0);
        $ledger = PhaseClockLedger::observeLease($ledger, false, 50_000);
        $ledger = PhaseClockLedger::observeLease($ledger, true, 51_000);

        self::assertSame(PhaseClockLedger::INTERACTION_CAP_MS, PhaseClockLedger::leaseRemainingMs($ledger, 51_000));
        self::assertSame(PhaseClockLedger::LEASE_HORIZON_MS + 4_000, PhaseClockLedger::extraMs($ledger, 55_000), 'el arriendo sin renovar sólo cuenta hasta su horizonte');
    }

    public function test_chained_interactions_cannot_hold_one_window_beyond_the_total_cap(): void
    {
        $ledger = PhaseClockLedger::blank('sig');
        $now = 0;
        // Abrir, usar casi todo el sub-temporizador y cerrar, una y otra vez.
        for ($i = 0; $i < 10; $i++) {
            for ($tick = 0; $tick < 11; $tick++) {
                $ledger = PhaseClockLedger::observeLease($ledger, true, $now) ?? $ledger;
                $now += 5_000;
            }
            $ledger = PhaseClockLedger::observeLease($ledger, false, $now) ?? $ledger;
            $now += 1_000;
        }

        self::assertLessThanOrEqual(PhaseClockLedger::LEASE_CAP_MS, PhaseClockLedger::extraMs($ledger, $now));
        self::assertSame(PhaseClockLedger::LEASE_CAP_MS, (int) $ledger['lease_used_ms']);
    }

    public function test_the_response_and_talisman_war_windows_carry_their_own_clock(): void
    {
        $response = [
            'phase_code' => 'batalla_mitologica', 'step_code' => 'guerra_talismanes', 'active_player_id' => '1',
            'response_window' => ['status' => 'open', 'holder_player_id' => '2', 'deadline' => '2026-10-01T10:00:30+00:00'],
            'combat_priority_window' => ['status' => 'suspended', 'holder_player_id' => '1', 'deadline' => '2026-10-01T10:00:00+00:00'],
        ];
        self::assertSame('response_window', TimedPhaseWindows::clockKey($response));
        self::assertSame('2', TimedPhaseWindows::clockHolderId($response, 'response_window'));

        $war = $response;
        $war['response_window'] = null;
        $war['combat_priority_window']['status'] = 'open';
        self::assertSame('combat_priority_window', TimedPhaseWindows::clockKey($war));
        self::assertSame('1', TimedPhaseWindows::clockHolderId($war, 'combat_priority_window'));

        // Sin ninguna de las dos abiertas, manda la ventana de fase de siempre.
        $war['combat_priority_window']['status'] = 'closed';
        self::assertNull(TimedPhaseWindows::clockKey($war));
    }

    public function test_the_server_hold_wins_over_a_running_lease_without_double_counting(): void
    {
        $ledger = PhaseClockLedger::observeLease(PhaseClockLedger::blank('sig'), true, 0);
        $ledger = PhaseClockLedger::observeHold($ledger, true, 4_000);

        self::assertNull(PhaseClockLedger::observeLease($ledger, true, 6_000), 'con retención del servidor no se arrienda');
        self::assertSame(10_000, PhaseClockLedger::extraMs($ledger, 10_000), '4 s de arriendo + 6 s de retención');
    }

    public function test_the_window_signature_changes_when_the_window_is_reopened(): void
    {
        $state = [
            'phase_code' => 'final',
            'final_phase_window' => ['opened_at' => 'A', 'deadline' => '2026-10-01T10:00:08+00:00'],
        ];
        $reopened = $state;
        $reopened['final_phase_window']['deadline'] = '2026-10-01T10:01:08+00:00';

        self::assertNotSame(TimedPhaseWindows::signature($state), TimedPhaseWindows::signature($reopened));
        self::assertNull(TimedPhaseWindows::signature(['phase_code' => 'batalla_mitologica', 'step_code' => 'declaracion_bloqueo']));
    }
}
