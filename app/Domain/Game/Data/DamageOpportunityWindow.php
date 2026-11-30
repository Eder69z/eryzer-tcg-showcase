<?php

namespace App\Domain\Game\Data;

use App\Domain\Game\Enums\DamageAssignmentStep;
use DomainException;

final readonly class DamageOpportunityWindow
{
    /** @param non-empty-list<string> $playerOrder */
    public function __construct(
        public DamageAssignmentStep $step,
        public array $playerOrder,
        public int $position = 0,
    ) {
        if (! in_array($step, [
            DamageAssignmentStep::BeforeDamageResponses,
            DamageAssignmentStep::AfterDamageResponses,
            DamageAssignmentStep::DestructionPrevention,
        ], true)) {
            throw new DomainException('INVALID_DAMAGE_OPPORTUNITY_STEP');
        }
        if ($playerOrder === [] || in_array('', $playerOrder, true) || count($playerOrder) !== count(array_unique($playerOrder))) {
            throw new DomainException('INVALID_DAMAGE_OPPORTUNITY_PLAYERS');
        }
        if ($position < 0 || $position >= count($playerOrder)) {
            throw new DomainException('INVALID_DAMAGE_OPPORTUNITY_POSITION');
        }
    }

    public function holderPlayerId(): string
    {
        return $this->playerOrder[$this->position];
    }

    /** @return array{window:?self,complete:bool} */
    public function pass(string $playerId): array
    {
        if ($playerId !== $this->holderPlayerId()) {
            throw new DomainException('DAMAGE_OPPORTUNITY_NOT_HELD');
        }
        $next = $this->position + 1;
        if ($next >= count($this->playerOrder)) {
            return ['window' => null, 'complete' => true];
        }

        return ['window' => new self($this->step, $this->playerOrder, $next), 'complete' => false];
    }

    /** @return array<string,mixed> */
    public function toArray(): array
    {
        return [
            'step' => $this->step->value,
            'player_order' => $this->playerOrder,
            'position' => $this->position,
            'holder_player_id' => $this->holderPlayerId(),
            'status' => 'open',
        ];
    }

    /** @param array<string,mixed> $window */
    public static function fromArray(array $window): self
    {
        return new self(
            DamageAssignmentStep::from((string) ($window['step'] ?? '')),
            array_values(array_map('strval', (array) ($window['player_order'] ?? []))),
            (int) ($window['position'] ?? 0),
        );
    }
}
