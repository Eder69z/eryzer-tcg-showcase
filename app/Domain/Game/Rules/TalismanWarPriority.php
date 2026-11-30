<?php

namespace App\Domain\Game\Rules;

use App\Domain\Game\Data\CombatState;
use DomainException;

final class TalismanWarPriority
{
    private int $prioritySeconds;

    public function __construct(int $prioritySeconds = 45)
    {
        $this->prioritySeconds = max(1, $prioritySeconds);
    }

    /**
     * @param  array<string,mixed>  $state
     * @return array{state:array<string,mixed>,decision:string}
     */
    public function pass(array $state, string $playerId, string $otherPlayerId): array
    {
        $window = (array) ($state['combat_priority_window'] ?? []);
        if (($window['status'] ?? null) !== 'open'
            || ($state['step_code'] ?? null) !== 'guerra_talismanes'
            || data_get($state, 'response_window.status') === 'open'
            || (array) ($state['action_stack'] ?? []) !== []) {
            throw new DomainException('TALISMAN_WAR_PRIORITY_NOT_OPEN');
        }
        if ((string) ($window['holder_player_id'] ?? '') !== $playerId) {
            throw new DomainException('PRIORITY_NOT_HELD');
        }
        if (($window['policy']['id'] ?? null) !== ResponseWindowPolicy::talismanWar()->id
            || ($window['policy']['status'] ?? null) !== RuleKnowledgeStatus::Verified->value) {
            throw new DomainException('INVALID_TALISMAN_WAR_POLICY');
        }

        $passes = (int) ($window['consecutive_passes'] ?? 0) + 1;
        $state['combat_priority_window']['consecutive_passes'] = $passes;
        $state['combat_priority_window']['last_pass_player_id'] = $playerId;
        if ($passes < ResponseWindowPolicy::talismanWar()->passesToResolve) {
            $state['combat_priority_window']['holder_player_id'] = $otherPlayerId;
            $state['combat_priority_window']['deadline'] = now()->addSeconds($this->prioritySeconds)->toIso8601String();
            $state['priority_player_id'] = $otherPlayerId;

            return ['state' => $state, 'decision' => 'handoff'];
        }

        $combat = CombatState::fromArray((array) ($state['combat'] ?? []))->afterTalismanWar();
        $state['combat'] = $combat->toArray();
        $state['combat_priority_window']['status'] = 'closed';
        $state['combat_priority_window']['holder_player_id'] = null;
        $state['step_code'] = 'asignacion_dano';
        $state['priority_player_id'] = $combat->attackingPlayerId;

        return ['state' => $state, 'decision' => 'damage_assignment'];
    }
}
