<?php

namespace App\Domain\Game\Data;

use InvalidArgumentException;

final readonly class ActionIntent
{
    /**
     * @param  list<string>  $targetInstanceIds
     * @param  array<string,mixed>  $choices
     * @param  array<string,mixed>  $costs
     * @param  array<string,mixed>  $metadata
     */
    public function __construct(
        public string $clientActionId,
        public int $expectedVersion,
        public string $actorId,
        public string $actionType,
        public ?string $sourceInstanceId = null,
        public ?string $sourceZone = null,
        public ?string $mode = null,
        public array $targetInstanceIds = [],
        public array $choices = [],
        public array $costs = [],
        public array $metadata = [],
    ) {
        if ($clientActionId === '' || $actorId === '' || $actionType === '') {
            throw new InvalidArgumentException('Action intent requires client ID, actor and type.');
        }
        if ($expectedVersion < 0) {
            throw new InvalidArgumentException('Expected state version cannot be negative.');
        }
        if (count($targetInstanceIds) !== count(array_unique($targetInstanceIds))) {
            throw new InvalidArgumentException('Action targets must be unique.');
        }
    }
}
