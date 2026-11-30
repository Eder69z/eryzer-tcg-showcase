<?php

namespace App\Domain\Game\Data;

use App\Domain\Game\Enums\DamageAssignmentStep;
use DomainException;

final readonly class DamageAssignmentState
{
    /**
     * @param  list<DamageAssignmentStep>  $sequence
     * @param  array<string,mixed>|null  $calculation
     */
    public function __construct(
        public array $sequence,
        public int $position = 0,
        public ?array $calculation = null,
    ) {
        if ($sequence === [] || $sequence[array_key_last($sequence)] !== DamageAssignmentStep::Complete) {
            throw new DomainException('INVALID_DAMAGE_SEQUENCE');
        }
        if ($position < 0 || $position >= count($sequence)) {
            throw new DomainException('INVALID_DAMAGE_POSITION');
        }
        if (count($sequence) !== count(array_unique(array_map(
            static fn (DamageAssignmentStep $step): string => $step->value,
            $sequence,
        )))) {
            throw new DomainException('DUPLICATE_DAMAGE_STEP');
        }
    }

    public function current(): DamageAssignmentStep
    {
        return $this->sequence[$this->position];
    }

    /** @param array<string,mixed>|null $calculation */
    public function advance(?array $calculation = null): self
    {
        if ($this->current() === DamageAssignmentStep::Complete) {
            throw new DomainException('DAMAGE_ASSIGNMENT_ALREADY_COMPLETE');
        }
        if ($this->current() === DamageAssignmentStep::Calculate && $calculation === null) {
            throw new DomainException('DAMAGE_CALCULATION_REQUIRED');
        }

        return new self(
            $this->sequence,
            $this->position + 1,
            $calculation ?? $this->calculation,
        );
    }

    /** @return array<string,mixed> */
    public function toArray(): array
    {
        return [
            'sequence' => array_map(
                static fn (DamageAssignmentStep $step): string => $step->value,
                $this->sequence,
            ),
            'position' => $this->position,
            'current_step' => $this->current()->value,
            'calculation' => $this->calculation,
        ];
    }

    /** @param array<string,mixed> $state */
    public static function fromArray(array $state): self
    {
        return new self(
            array_map(
                static fn (string $step): DamageAssignmentStep => DamageAssignmentStep::from($step),
                array_values(array_map('strval', (array) ($state['sequence'] ?? []))),
            ),
            (int) ($state['position'] ?? 0),
            isset($state['calculation']) && is_array($state['calculation'])
                ? $state['calculation']
                : null,
        );
    }
}
