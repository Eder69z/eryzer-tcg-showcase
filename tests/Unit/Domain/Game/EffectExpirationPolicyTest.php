<?php

namespace Tests\Unit\Domain\Game;

use App\Domain\Game\Data\CanonicalGameEvent;
use App\Domain\Game\Data\EffectDuration;
use App\Domain\Game\Enums\CanonicalEventType;
use App\Domain\Game\Rules\EffectExpirationPolicy;
use PHPUnit\Framework\TestCase;

final class EffectExpirationPolicyTest extends TestCase
{
    public function test_structured_duration_expires_only_on_the_exact_canonical_event(): void
    {
        $effect = ['expires_when' => [
            'event' => 'phase_ended',
            'turn' => 4,
            'player_id' => 'p1',
            'phase' => 'vigilia',
        ]];
        $policy = new EffectExpirationPolicy;

        self::assertFalse($policy->expiresOn($effect, $this->event(CanonicalEventType::PhaseStarted)));
        self::assertFalse($policy->expiresOn($effect, $this->event(CanonicalEventType::PhaseEnded, ['turn_number' => 3, 'player_id' => 'p1', 'phase_code' => 'vigilia'])));
        self::assertTrue($policy->expiresOn($effect, $this->event(CanonicalEventType::PhaseEnded, ['turn_number' => 4, 'player_id' => 'p1', 'phase_code' => 'vigilia'])));
    }

    public function test_legacy_turn_end_is_normalized_without_breaking_old_snapshots(): void
    {
        $duration = EffectDuration::fromPayload(['expires' => 'turn_end', 'created_turn' => 7]);

        self::assertSame(['event' => 'turn_ended', 'turn' => 7], $duration->toArray());
        self::assertNull(EffectDuration::fromPayload(['expires' => 'turn_end'])->eventType);
        self::assertNull(EffectDuration::fromPayload(['expires' => 'permanent'])->toArray());
    }

    /** @param array<string,mixed> $payload */
    private function event(CanonicalEventType $type, array $payload = []): CanonicalGameEvent
    {
        return new CanonicalGameEvent('action-1', 'player-1', $type, 1, publicPayload: $payload);
    }
}
