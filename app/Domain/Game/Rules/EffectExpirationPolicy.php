<?php

namespace App\Domain\Game\Rules;

use App\Domain\Game\Data\CanonicalGameEvent;
use App\Domain\Game\Data\EffectDuration;

final class EffectExpirationPolicy
{
    /** @param array<string,mixed> $effect */
    public function expiresOn(array $effect, CanonicalGameEvent $event): bool
    {
        $duration = EffectDuration::fromPayload($effect);
        if ($duration->eventType === null || $duration->eventType !== $event->type) {
            return false;
        }

        $payload = $event->publicPayload;

        return ($duration->turnNumber === null || $duration->turnNumber === (int) ($payload['turn_number'] ?? 0))
            && ($duration->playerId === null || $duration->playerId === (string) ($payload['player_id'] ?? ''))
            && ($duration->phaseCode === null || $duration->phaseCode === (string) ($payload['phase_code'] ?? ''))
            && ($duration->stepCode === null || $duration->stepCode === (string) ($payload['step_code'] ?? ''));
    }
}
