<?php

namespace App\Domain\Game\Data;

final readonly class TriggerInstance
{
    public function __construct(
        public string $id,
        public string $definitionId,
        public string $definitionHash,
        public string $rulesRevision,
        public string $sourceInstanceId,
        public string $controllerPlayerId,
        public int $sourceStateVersion,
        public bool $optional,
        public CanonicalGameEvent $triggeringEvent,
        public ?string $effectDefinitionId = null,
        public ?int $effectVersionId = null,
        public ?string $oncePerTurnAbilityId = null,
        public ?string $sharedAnnounceAbilityId = null,
        public string $oncePerTurnScope = 'controller_ability_name',
        public int $maxUsesPerTurn = 1,
    ) {}
}
