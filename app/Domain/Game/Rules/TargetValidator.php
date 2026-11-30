<?php

namespace App\Domain\Game\Rules;

use App\Domain\Game\Data\TargetDefinition;
use App\Domain\Game\Data\TargetSelection;
use App\Domain\Game\Enums\TargetControllerRelation;
use DomainException;

final class TargetValidator
{
    /**
     * The same method is used at declaration and resolution. A target that no
     * longer matches the definition is invalid; effects decide separately how
     * to resolve when some or all targets become invalid.
     *
     * @param  list<string>  $selectedInstanceIds
     * @param  array<string,array{controller_player_id:string,zone:string,card_type:string,visibility:string}>  $candidatesById
     */
    public function validate(
        TargetDefinition $definition,
        string $actorPlayerId,
        string $opponentPlayerId,
        array $selectedInstanceIds,
        array $candidatesById,
    ): TargetSelection {
        if (count($selectedInstanceIds) !== count(array_unique($selectedInstanceIds))) {
            throw new DomainException('DUPLICATE_TARGET');
        }
        if (count($selectedInstanceIds) < $definition->minimum
            || count($selectedInstanceIds) > $definition->maximum) {
            throw new DomainException('INVALID_TARGET_COUNT');
        }

        foreach ($selectedInstanceIds as $instanceId) {
            $candidate = $candidatesById[$instanceId] ?? throw new DomainException('TARGET_NOT_FOUND');
            if (! in_array($candidate['zone'], $definition->zones, true)) {
                throw new DomainException('TARGET_ZONE_INVALID');
            }
            if ($definition->publicInformationOnly && $candidate['visibility'] !== 'public') {
                throw new DomainException('TARGET_NOT_PUBLIC');
            }
            if ($definition->cardTypes !== []
                && ! in_array($this->normalize($candidate['card_type']), $this->normalized($definition->cardTypes), true)) {
                throw new DomainException('TARGET_TYPE_INVALID');
            }

            $expectedController = match ($definition->controllerRelation) {
                TargetControllerRelation::Any => null,
                TargetControllerRelation::Self => $actorPlayerId,
                TargetControllerRelation::Opponent => $opponentPlayerId,
            };
            if ($expectedController !== null && $candidate['controller_player_id'] !== $expectedController) {
                throw new DomainException('TARGET_CONTROLLER_INVALID');
            }
        }

        return new TargetSelection($definition->id, $selectedInstanceIds);
    }

    /** @param list<string> $values */
    private function normalized(array $values): array
    {
        return array_map($this->normalize(...), $values);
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
