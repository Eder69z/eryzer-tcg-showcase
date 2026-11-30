<?php

namespace Tests\Unit\Domain\Game;

use App\Domain\Game\Data\TargetDefinition;
use App\Domain\Game\Enums\TargetControllerRelation;
use App\Domain\Game\Rules\TargetValidator;
use DomainException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TargetValidatorTest extends TestCase
{
    public function test_same_validator_accepts_a_public_opponent_ally_at_declaration_and_resolution(): void
    {
        $definition = $this->definition();
        $candidates = ['target-1' => $this->candidate()];
        $validator = new TargetValidator;

        $declared = $validator->validate($definition, 'actor', 'opponent', ['target-1'], $candidates);
        $resolved = $validator->validate($definition, 'actor', 'opponent', $declared->instanceIds, $candidates);

        self::assertSame(['target-1'], $resolved->instanceIds);
    }

    #[DataProvider('invalidTargets')]
    public function test_target_fails_closed_when_its_state_no_longer_matches(array $candidate, string $error): void
    {
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage($error);

        (new TargetValidator)->validate(
            $this->definition(),
            'actor',
            'opponent',
            ['target-1'],
            ['target-1' => $candidate],
        );
    }

    public static function invalidTargets(): array
    {
        return [
            'moved zone' => [['controller_player_id' => 'opponent', 'zone' => 'cemetery', 'card_type' => 'Aliado', 'visibility' => 'public'], 'TARGET_ZONE_INVALID'],
            'hidden information' => [['controller_player_id' => 'opponent', 'zone' => 'defense_line', 'card_type' => 'Aliado', 'visibility' => 'private'], 'TARGET_NOT_PUBLIC'],
            'wrong type' => [['controller_player_id' => 'opponent', 'zone' => 'defense_line', 'card_type' => 'Oro', 'visibility' => 'public'], 'TARGET_TYPE_INVALID'],
            'changed controller' => [['controller_player_id' => 'actor', 'zone' => 'defense_line', 'card_type' => 'Aliado', 'visibility' => 'public'], 'TARGET_CONTROLLER_INVALID'],
        ];
    }

    private function definition(): TargetDefinition
    {
        return new TargetDefinition(
            id: 'opponent-ally',
            minimum: 1,
            maximum: 1,
            zones: ['defense_line', 'attack_line'],
            cardTypes: ['Aliado'],
            controllerRelation: TargetControllerRelation::Opponent,
        );
    }

    private function candidate(): array
    {
        return [
            'controller_player_id' => 'opponent',
            'zone' => 'defense_line',
            'card_type' => 'Aliado',
            'visibility' => 'public',
        ];
    }
}
