<?php

namespace App\Domain\Game\Rules;

use DomainException;

final class ResponseWindowPolicyRegistry
{
    /** @param array<string,mixed> $snapshot */
    public function restore(array $snapshot): ResponseWindowPolicy
    {
        $policy = match ($snapshot['id'] ?? null) {
            'legacy-response-chain-v1' => ResponseWindowPolicy::legacyCompatibility(),
            'imperio-normal-response-v1' => ResponseWindowPolicy::normalResponse(),
            'talisman-war-priority-v1' => ResponseWindowPolicy::talismanWar(),
            default => throw new DomainException('UNKNOWN_RESPONSE_WINDOW_POLICY'),
        };

        if ($snapshot !== $policy->snapshot()) {
            throw new DomainException('RESPONSE_WINDOW_POLICY_MISMATCH');
        }

        return $policy;
    }
}
