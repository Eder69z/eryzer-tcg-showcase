<?php

namespace Tests\Unit\Domain\Game;

use App\Domain\Game\Data\DamageAssignmentState;
use App\Domain\Game\Enums\DamageAssignmentStep;
use App\Domain\Game\Enums\GameFormat;
use App\Domain\Game\Rules\DamageAssignmentSequence;
use App\Domain\Game\Rules\DamageOpportunityPolicy;
use DomainException;
use PHPUnit\Framework\TestCase;

final class DamageOpportunityPolicyTest extends TestCase
{
    public function test_furia_damage_response_is_an_opportunity_for_the_defender(): void
    {
        $window = (new DamageOpportunityPolicy)->open(
            GameFormat::FuriaExtendido,
            DamageAssignmentStep::BeforeDamageResponses,
            'active',
            'defender',
        );

        self::assertSame('defender', $window->holderPlayerId());
        self::assertTrue($window->pass('defender')['complete']);
    }

    public function test_imperio_opens_the_defenders_prevention_before_receiving_damage(): void
    {
        $window = (new DamageOpportunityPolicy)->open(
            GameFormat::Imperio,
            DamageAssignmentStep::BeforeDamageResponses,
            'attacker',
            'defender',
        );

        self::assertSame('defender', $window->holderPlayerId());
        self::assertSame(DamageAssignmentStep::BeforeDamageResponses, $window->step);
    }

    public function test_destruction_prevention_starts_with_active_player_then_defender(): void
    {
        $window = (new DamageOpportunityPolicy)->open(
            GameFormat::FuriaExtendido,
            DamageAssignmentStep::DestructionPrevention,
            'active',
            'defender',
        );
        $next = $window->pass('active');

        self::assertFalse($next['complete']);
        self::assertSame('defender', $next['window']->holderPlayerId());
        self::assertTrue($next['window']->pass('defender')['complete']);
    }

    public function test_player_out_of_order_cannot_pass(): void
    {
        $window = (new DamageOpportunityPolicy)->open(
            GameFormat::FuriaExtendido,
            DamageAssignmentStep::DestructionPrevention,
            'active',
            'defender',
        );

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('DAMAGE_OPPORTUNITY_NOT_HELD');
        $window->pass('defender');
    }

    public function test_after_damage_window_is_skipped_when_no_card_can_act_in_it(): void
    {
        $result = (new DamageOpportunityPolicy)->enterCurrentStep(
            $this->stateAt(GameFormat::FuriaExtendido, DamageAssignmentStep::AfterDamageResponses),
            GameFormat::FuriaExtendido,
        );

        self::assertSame(['after_damage_responses'], $result['skipped']);
        self::assertSame('destroy_combatants', $result['state']['damage_assignment']['current_step']);
        self::assertNull($result['state']['damage_opportunity_window']);
        self::assertSame('active', $result['state']['priority_player_id']);
    }

    public function test_destruction_prevention_window_is_skipped_when_no_card_can_act_in_it(): void
    {
        $result = (new DamageOpportunityPolicy)->enterCurrentStep(
            $this->stateAt(GameFormat::FuriaExtendido, DamageAssignmentStep::DestructionPrevention),
            GameFormat::FuriaExtendido,
        );

        self::assertSame(['destruction_prevention'], $result['skipped']);
        self::assertSame('apply_destruction', $result['state']['damage_assignment']['current_step']);
        self::assertNull($result['state']['damage_opportunity_window']);
    }

    public function test_a_skipped_window_opens_again_once_a_card_can_act_in_it(): void
    {
        $policy = new DamageOpportunityPolicy([
            DamageAssignmentStep::AfterDamageResponses,
            DamageAssignmentStep::DestructionPrevention,
        ]);

        $after = $policy->enterCurrentStep(
            $this->stateAt(GameFormat::FuriaExtendido, DamageAssignmentStep::AfterDamageResponses),
            GameFormat::FuriaExtendido,
        );
        self::assertSame([], $after['skipped']);
        self::assertSame('after_damage_responses', $after['state']['damage_assignment']['current_step']);
        self::assertSame('defender', $after['state']['damage_opportunity_window']['holder_player_id']);
        self::assertSame('defender', $after['state']['priority_player_id']);

        $prevention = $policy->enterCurrentStep(
            $this->stateAt(GameFormat::FuriaExtendido, DamageAssignmentStep::DestructionPrevention),
            GameFormat::FuriaExtendido,
        );
        self::assertSame([], $prevention['skipped']);
        self::assertSame('active', $prevention['state']['damage_opportunity_window']['holder_player_id']);
    }

    public function test_before_damage_window_still_opens_for_the_defender(): void
    {
        foreach ([GameFormat::Imperio, GameFormat::FuriaExtendido] as $format) {
            $result = (new DamageOpportunityPolicy)->enterCurrentStep(
                $this->stateAt($format, DamageAssignmentStep::BeforeDamageResponses),
                $format,
            );

            self::assertSame([], $result['skipped']);
            self::assertSame('before_damage_responses', $result['state']['damage_assignment']['current_step']);
            self::assertSame('defender', $result['state']['damage_opportunity_window']['holder_player_id']);
            self::assertSame('defender', $result['state']['priority_player_id']);
        }
    }

    public function test_before_damage_window_is_skipped_when_its_holder_has_nothing_to_use(): void
    {
        foreach ([GameFormat::Imperio, GameFormat::FuriaExtendido] as $format) {
            $result = (new DamageOpportunityPolicy)->enterCurrentStep(
                $this->stateAt($format, DamageAssignmentStep::BeforeDamageResponses),
                $format,
                static fn (DamageAssignmentStep $step, string $playerId): bool => false,
            );

            self::assertSame(['before_damage_responses'], $result['skipped']);
            self::assertNull($result['state']['damage_opportunity_window']);
            self::assertSame('active', $result['state']['priority_player_id']);
            self::assertNotSame('before_damage_responses', $result['state']['damage_assignment']['current_step']);
        }
    }

    public function test_the_window_opens_when_any_of_its_holders_has_something_to_use(): void
    {
        $policy = new DamageOpportunityPolicy([DamageAssignmentStep::DestructionPrevention]);
        $asked = [];

        $result = $policy->enterCurrentStep(
            $this->stateAt(GameFormat::FuriaExtendido, DamageAssignmentStep::DestructionPrevention),
            GameFormat::FuriaExtendido,
            static function (DamageAssignmentStep $step, string $playerId) use (&$asked): bool {
                $asked[] = $playerId;

                return $playerId === 'defender';
            },
        );

        self::assertSame(['active', 'defender'], $asked);
        self::assertSame([], $result['skipped']);
        self::assertSame('active', $result['state']['damage_opportunity_window']['holder_player_id']);
    }

    public function test_steps_that_are_not_opportunity_windows_are_left_untouched(): void
    {
        $state = $this->stateAt(GameFormat::FuriaExtendido, DamageAssignmentStep::DestroyCombatants);

        $result = (new DamageOpportunityPolicy)->enterCurrentStep($state, GameFormat::FuriaExtendido);

        self::assertSame([], $result['skipped']);
        self::assertSame($state, $result['state']);
    }

    /** @return array<string, mixed> */
    private function stateAt(GameFormat $format, DamageAssignmentStep $step): array
    {
        $sequence = (new DamageAssignmentSequence)->start($format)->sequence;

        return [
            'active_player_id' => 'active',
            'priority_player_id' => 'active',
            'combat' => ['attacking_player_id' => 'active', 'defending_player_id' => 'defender'],
            'damage_assignment' => (new DamageAssignmentState(
                $sequence,
                (int) array_search($step, $sequence, true),
                ['total_castle_damage' => 3],
            ))->toArray(),
            'damage_opportunity_window' => null,
        ];
    }
}
