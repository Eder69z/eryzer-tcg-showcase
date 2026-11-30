<?php

namespace Tests\Unit\Domain\Game;

use App\Domain\Game\Data\CombatState;
use App\Domain\Game\Enums\CombatStep;
use App\Domain\Game\Rules\ResponseWindowPolicy;
use App\Domain\Game\Rules\TalismanWarPriority;
use PHPUnit\Framework\TestCase;

final class TalismanWarPriorityTest extends TestCase
{
    public function test_defender_passes_first_and_two_consecutive_passes_advance_to_damage(): void
    {
        $state = $this->state();
        $first = (new TalismanWarPriority)->pass($state, 'defender', 'attacker');
        $second = (new TalismanWarPriority)->pass($first['state'], 'attacker', 'defender');

        self::assertSame('handoff', $first['decision']);
        self::assertSame('attacker', $first['state']['priority_player_id']);
        self::assertSame('damage_assignment', $second['decision']);
        self::assertSame('asignacion_dano', $second['state']['step_code']);
        self::assertSame(CombatStep::DamageAssignment->value, $second['state']['combat']['step']);
    }

    public function test_combat_priority_cannot_pass_while_a_normal_response_is_open(): void
    {
        $state = $this->state();
        $state['response_window'] = ['status' => 'open'];
        $state['action_stack'] = [['stack_id' => 'talisman-1']];

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('TALISMAN_WAR_PRIORITY_NOT_OPEN');

        (new TalismanWarPriority)->pass($state, 'defender', 'attacker');
    }

    /** @return array<string,mixed> */
    private function state(): array
    {
        $combat = (new CombatState(
            CombatStep::DeclareBlockers,
            'attacker',
            'defender',
            ['ally-1'],
        ))->withDeclaredBlockers([])->afterBlockDeclarationTriggers();

        return [
            'step_code' => 'guerra_talismanes',
            'priority_player_id' => 'defender',
            'combat' => $combat->toArray(),
            'combat_priority_window' => [
                'status' => 'open',
                'holder_player_id' => 'defender',
                'consecutive_passes' => 0,
                'policy' => ResponseWindowPolicy::talismanWar()->snapshot(),
            ],
        ];
    }
}
