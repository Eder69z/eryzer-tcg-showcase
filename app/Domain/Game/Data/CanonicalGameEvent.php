<?php

namespace App\Domain\Game\Data;

use App\Domain\Game\Enums\CanonicalEventType;
use InvalidArgumentException;

final readonly class CanonicalGameEvent
{
    /**
     * @param  array<string,mixed>  $publicPayload
     * @param  array<string,array<string,mixed>>  $privatePayloadByPlayer
     */
    public function __construct(
        public string $clientActionId,
        public string $actorId,
        public CanonicalEventType $type,
        public int $stateVersion,
        public ?string $sourceInstanceId = null,
        public array $publicPayload = [],
        public array $privatePayloadByPlayer = [],
    ) {
        if ($clientActionId === '' || $actorId === '') {
            throw new InvalidArgumentException('Canonical event requires action ID and actor.');
        }
        if ($stateVersion < 1) {
            throw new InvalidArgumentException('Canonical event state version must be positive.');
        }
    }

    /** @return array<string,mixed> */
    public function toArray(): array
    {
        return [
            'client_action_id' => $this->clientActionId,
            'actor_id' => $this->actorId,
            'type' => $this->type->value,
            'state_version' => $this->stateVersion,
            'source_instance_id' => $this->sourceInstanceId,
            'public_payload' => $this->publicPayload,
            'private_payload_by_player' => $this->privatePayloadByPlayer,
        ];
    }
}
