<?php

namespace App\Domain\Game\Rules;

use App\Domain\Game\Data\BlockAssignment;
use DomainException;

final class BlockAssignmentValidator
{
    /**
     * @param  list<string>  $declaredAttackerIds
     * @param  list<array{id:string,controller_player_id:string,zone:string,card_type:string}>  $candidateBlockers
     * @param  array<string,string>  $blockerIdByAttackerId
     * @param  list<string>  $unblockableAttackerIds
     * @param  list<string>  $unblockableBlockerIds  Bloqueadores que pueden bloquear a un Imbloqueable (DAR FX 8.16, Heracles Invencible).
     * @param  list<string>  $multiBlockerIds  Bloqueadores que pueden bloquear a varios atacantes (Benkei).
     */
    public function validate(
        string $defenderPlayerId,
        array $declaredAttackerIds,
        array $candidateBlockers,
        array $blockerIdByAttackerId,
        array $unblockableAttackerIds = [],
        array $unblockableBlockerIds = [],
        array $multiBlockerIds = [],
    ): BlockAssignment {
        if ($defenderPlayerId === '' || $declaredAttackerIds === []) {
            throw new DomainException('INVALID_COMBAT_STATE');
        }
        if (count($declaredAttackerIds) !== count(array_unique($declaredAttackerIds))) {
            throw new DomainException('DUPLICATE_ATTACKER');
        }
        if (array_diff(array_keys($blockerIdByAttackerId), $declaredAttackerIds) !== []) {
            throw new DomainException('UNKNOWN_ATTACKER');
        }
        foreach ($blockerIdByAttackerId as $attackerId => $blockerId) {
            if (in_array((string) $attackerId, $unblockableAttackerIds, true)
                && ! in_array((string) $blockerId, $unblockableBlockerIds, true)) {
                throw new DomainException('ATTACKER_IS_UNBLOCKABLE');
            }
        }

        $assignedBlockerIds = array_values(array_unique(array_map('strval', $blockerIdByAttackerId)));
        $singleBlockerIds = array_values(array_filter(
            array_map('strval', $blockerIdByAttackerId),
            static fn (string $blockerId): bool => ! in_array($blockerId, $multiBlockerIds, true),
        ));
        if (count($singleBlockerIds) !== count(array_unique($singleBlockerIds))) {
            throw new DomainException('BLOCKER_ASSIGNED_MORE_THAN_ONCE');
        }

        $blockersById = [];
        foreach ($candidateBlockers as $blocker) {
            $blockersById[$blocker['id']] = $blocker;
        }
        foreach ($assignedBlockerIds as $blockerId) {
            $blocker = $blockersById[$blockerId] ?? throw new DomainException('UNKNOWN_BLOCKER');
            if ($blocker['controller_player_id'] !== $defenderPlayerId) {
                throw new DomainException('BLOCKER_NOT_CONTROLLED_BY_DEFENDER');
            }
            if ($blocker['zone'] !== 'defense_line') {
                throw new DomainException('BLOCKER_NOT_IN_DEFENSE_LINE');
            }
            if (! str_contains($this->normalize($blocker['card_type']), 'aliado')) {
                throw new DomainException('BLOCKER_NOT_ALLY');
            }
        }

        return new BlockAssignment($blockerIdByAttackerId);
    }

    private function normalize(string $value): string
    {
        return str_replace(
            ['á', 'é', 'í', 'ó', 'ú', 'ü'],
            ['a', 'e', 'i', 'o', 'u', 'u'],
            mb_strtolower(trim($value)),
        );
    }
}
