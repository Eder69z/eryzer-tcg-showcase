<?php

namespace Tests\Unit\Domain\Game;

use App\Domain\Game\Rules\BlockAssignmentValidator;
use DomainException;
use PHPUnit\Framework\TestCase;

final class BlockAssignmentValidatorTest extends TestCase
{
    public function test_defender_may_assign_distinct_allies_or_choose_no_blocks(): void
    {
        $validator = new BlockAssignmentValidator;
        $candidates = [
            $this->blocker('blocker-1'),
            $this->blocker('blocker-2'),
        ];

        $assigned = $validator->validate(
            'defender',
            ['attacker-1', 'attacker-2'],
            $candidates,
            ['attacker-1' => 'blocker-2'],
        );
        $empty = $validator->validate('defender', ['attacker-1'], $candidates, []);

        self::assertSame(['attacker-1' => 'blocker-2'], $assigned->blockerIdByAttackerId);
        self::assertSame([], $empty->blockerIdByAttackerId);
    }

    public function test_same_blocker_cannot_be_assigned_twice(): void
    {
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('BLOCKER_ASSIGNED_MORE_THAN_ONCE');

        (new BlockAssignmentValidator)->validate(
            'defender',
            ['attacker-1', 'attacker-2'],
            [$this->blocker('blocker-1')],
            ['attacker-1' => 'blocker-1', 'attacker-2' => 'blocker-1'],
        );
    }

    public function test_a_multi_blocker_may_be_assigned_to_several_attackers(): void
    {
        // Benkei: "Puede bloquear cualquier cantidad de Aliados".
        $assigned = (new BlockAssignmentValidator)->validate(
            'defender',
            ['attacker-1', 'attacker-2'],
            [$this->blocker('blocker-1')],
            ['attacker-1' => 'blocker-1', 'attacker-2' => 'blocker-1'],
            multiBlockerIds: ['blocker-1'],
        );

        self::assertSame(['attacker-1' => 'blocker-1', 'attacker-2' => 'blocker-1'], $assigned->blockerIdByAttackerId);
    }

    public function test_cannot_block_with_an_opponent_card(): void
    {
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('BLOCKER_NOT_CONTROLLED_BY_DEFENDER');

        (new BlockAssignmentValidator)->validate(
            'defender',
            ['attacker-1'],
            [$this->blocker('blocker-1', 'attacker')],
            ['attacker-1' => 'blocker-1'],
        );
    }

    public function test_cannot_assign_a_blocker_to_an_unblockable_attacker(): void
    {
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('ATTACKER_IS_UNBLOCKABLE');

        (new BlockAssignmentValidator)->validate(
            'defender',
            ['attacker-1'],
            [$this->blocker('blocker-1')],
            ['attacker-1' => 'blocker-1'],
            ['attacker-1'],
        );
    }

    public function test_an_enabled_blocker_may_block_an_unblockable_attacker_but_others_may_not(): void
    {
        // Heracles Invencible (DAR FX 8.16): sólo el bloqueador habilitado levanta Imbloqueable.
        $assigned = (new BlockAssignmentValidator)->validate(
            'defender',
            ['attacker-1'],
            [$this->blocker('guardian-1'), $this->blocker('blocker-2')],
            ['attacker-1' => 'guardian-1'],
            ['attacker-1'],
            ['guardian-1'],
        );
        self::assertSame(['attacker-1' => 'guardian-1'], $assigned->blockerIdByAttackerId);

        $this->expectExceptionMessage('ATTACKER_IS_UNBLOCKABLE');
        (new BlockAssignmentValidator)->validate(
            'defender',
            ['attacker-1'],
            [$this->blocker('guardian-1'), $this->blocker('blocker-2')],
            ['attacker-1' => 'blocker-2'],
            ['attacker-1'],
            ['guardian-1'],
        );
    }

    /** @return array{id:string,controller_player_id:string,zone:string,card_type:string} */
    private function blocker(string $id, string $controller = 'defender'): array
    {
        return [
            'id' => $id,
            'controller_player_id' => $controller,
            'zone' => 'defense_line',
            'card_type' => 'Aliado',
        ];
    }
}
