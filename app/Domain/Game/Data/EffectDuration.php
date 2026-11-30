<?php

namespace App\Domain\Game\Data;

use App\Domain\Game\Enums\CanonicalEventType;
use InvalidArgumentException;

final readonly class EffectDuration
{
    public function __construct(
        public ?CanonicalEventType $eventType,
        public ?int $turnNumber = null,
        public ?string $playerId = null,
        public ?string $phaseCode = null,
        public ?string $stepCode = null,
    ) {
        if ($turnNumber !== null && $turnNumber < 1) {
            throw new InvalidArgumentException('Duration turn must be positive.');
        }
    }

    /** @param array<string,mixed> $payload */
    public static function fromPayload(array $payload): self
    {
        $condition = (array) ($payload['expires_when'] ?? []);
        if (isset($condition['event'])) {
            return new self(
                eventType: CanonicalEventType::from((string) $condition['event']),
                turnNumber: isset($condition['turn']) ? (int) $condition['turn'] : null,
                playerId: isset($condition['player_id']) ? (string) $condition['player_id'] : null,
                phaseCode: isset($condition['phase']) ? (string) $condition['phase'] : null,
                stepCode: isset($condition['step']) ? (string) $condition['step'] : null,
            );
        }

        return match ($payload['expires'] ?? 'permanent') {
            'turn_end' => isset($payload['created_turn'])
                ? new self(CanonicalEventType::TurnEnded, (int) $payload['created_turn'])
                : new self(null),
            'permanent' => new self(null),
            default => new self(null),
        };
    }

    /**
     * `expires: battle_end` («durante la Batalla Mitológica», ADR-2206): vence al terminar la Batalla
     * Mitológica, es decir al llegar a la Fase Final de ese turno (DAR IMP abr-2026, 5 C y 5 D,
     * pp. 9-10; DAR FX 7.C). La poda real es la de fin de turno; hasta entonces, quien lea el efecto
     * debe preguntar aquí si ya terminó.
     *
     * @param  array<string,mixed>  $effect
     * @param  array<string,mixed>  $state
     */
    public static function battleEnded(array $effect, array $state): bool
    {
        if (($effect['expires'] ?? null) !== 'battle_end') {
            return false;
        }
        $created = (int) ($effect['created_turn'] ?? 0);
        $turn = (int) ($state['turn_number'] ?? 0);

        return $turn > $created || ($turn === $created && ($state['phase_code'] ?? null) === 'final');
    }

    /** @return array<string,mixed>|null */
    public function toArray(): ?array
    {
        if ($this->eventType === null) {
            return null;
        }

        return array_filter([
            'event' => $this->eventType->value,
            'turn' => $this->turnNumber,
            'player_id' => $this->playerId,
            'phase' => $this->phaseCode,
            'step' => $this->stepCode,
        ], static fn (mixed $value): bool => $value !== null);
    }
}
