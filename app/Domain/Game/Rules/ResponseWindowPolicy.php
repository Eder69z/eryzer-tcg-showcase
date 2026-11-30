<?php

namespace App\Domain\Game\Rules;

final readonly class ResponseWindowPolicy
{
    public function __construct(
        public string $id,
        public RuleKnowledgeStatus $status,
        public int $passesToResolve,
        public ResolutionOrder $resolutionOrder,
        public string $source,
    ) {}

    public static function legacyCompatibility(): self
    {
        return new self(
            id: 'legacy-response-chain-v1',
            status: RuleKnowledgeStatus::Unverified,
            passesToResolve: 2,
            resolutionOrder: ResolutionOrder::LastInFirstOut,
            source: 'Historical compatibility behavior retained for immutable snapshots and replay.',
        );
    }

    public static function normalResponse(): self
    {
        return new self(
            id: 'imperio-normal-response-v1',
            status: RuleKnowledgeStatus::Unverified,
            passesToResolve: 1,
            resolutionOrder: ResolutionOrder::LastInFirstOut,
            source: 'DAR Imperio abril-2026, secciones 6.D y 7.3.D verifies the one-opportunity handoff; inherited LIFO resolution remains unverified.',
        );
    }

    public static function talismanWar(): self
    {
        return new self(
            id: 'talisman-war-priority-v1',
            status: RuleKnowledgeStatus::Verified,
            passesToResolve: 2,
            resolutionOrder: ResolutionOrder::RuleSetDefined,
            source: 'Official DAR: Guerra de Talismanes ends after both players pass consecutively.',
        );
    }

    /** @return array<string, int|string> */
    public function snapshot(): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status->value,
            'passes_to_resolve' => $this->passesToResolve,
            'resolution_order' => $this->resolutionOrder->value,
            'source' => $this->source,
        ];
    }
}
