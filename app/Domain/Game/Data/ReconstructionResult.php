<?php

namespace App\Domain\Game\Data;

final readonly class ReconstructionResult
{
    public function __construct(
        public bool $ok,
        public ?array $reconstructedState,
        public ?int $snapshotVersion,
        public ?int $finalVersion,
        public int $actionsApplied,
        public string $integrityStatus,
        public array $warnings,
        public array $errors,
        public ?string $engineVersion,
        public bool $replaySupported,
        public int $sequence = 0,
    ) {}
}
