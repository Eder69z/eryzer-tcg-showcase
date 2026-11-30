<?php

namespace App\Domain\Game\Rules;

final readonly class PutIntoPlayPolicy
{
    public function __construct(
        public RuleKnowledgeStatus $status,
        public ?bool $runsPlayPipeline,
        public ?bool $canBeAnnulled,
        public ?bool $triggersEntry,
    ) {}
}
