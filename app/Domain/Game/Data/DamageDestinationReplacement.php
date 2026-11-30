<?php

namespace App\Domain\Game\Data;

use App\Domain\Game\Enums\DamageDestination;
use InvalidArgumentException;

final readonly class DamageDestinationReplacement
{
    public function __construct(
        public string $id,
        public string $packetId,
        public DamageDestination $destination,
        public string $sourceInstanceId,
    ) {
        if ($id === '' || $packetId === '' || $sourceInstanceId === '') {
            throw new InvalidArgumentException('Damage destination replacement requires stable identity, packet and source.');
        }
    }

    /** @param array<string,mixed> $replacement */
    public static function fromArray(array $replacement): self
    {
        return new self(
            (string) ($replacement['id'] ?? ''),
            (string) ($replacement['packet_id'] ?? ''),
            DamageDestination::from((string) ($replacement['destination'] ?? '')),
            (string) ($replacement['source_instance_id'] ?? ''),
        );
    }
}
