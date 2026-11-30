<?php

namespace App\Domain\Game\Data;

use App\Domain\Game\Enums\DamageDestination;
use InvalidArgumentException;

final readonly class CombatDamagePacket
{
    /** @param non-empty-list<string> $sourceInstanceIds */
    public function __construct(
        public string $id,
        public array $sourceInstanceIds,
        public int $amount,
        public DamageDestination $destination = DamageDestination::Cemetery,
        public ?string $replacementSourceInstanceId = null,
    ) {
        if ($id === '' || $sourceInstanceIds === [] || in_array('', $sourceInstanceIds, true) || $amount <= 0) {
            throw new InvalidArgumentException('Damage packets require identity, source and positive amount.');
        }
    }

    public function withDestination(DamageDestination $destination, string $replacementSourceInstanceId): self
    {
        if ($replacementSourceInstanceId === '') {
            throw new InvalidArgumentException('Damage replacement requires a source.');
        }

        return new self($this->id, $this->sourceInstanceIds, $this->amount, $destination, $replacementSourceInstanceId);
    }

    /** @return array<string,mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'source_instance_ids' => $this->sourceInstanceIds,
            'amount' => $this->amount,
            'destination' => $this->destination->value,
            'replacement_source_instance_id' => $this->replacementSourceInstanceId,
        ];
    }

    /** @param array<string,mixed> $packet */
    public static function fromArray(array $packet): self
    {
        return new self(
            (string) ($packet['id'] ?? ''),
            array_values(array_map('strval', (array) ($packet['source_instance_ids'] ?? []))),
            (int) ($packet['amount'] ?? 0),
            DamageDestination::from((string) ($packet['destination'] ?? DamageDestination::Cemetery->value)),
            isset($packet['replacement_source_instance_id'])
                ? (string) $packet['replacement_source_instance_id']
                : null,
        );
    }
}
