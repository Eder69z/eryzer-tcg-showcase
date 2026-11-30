<?php

namespace App\Domain\Game\Data;

final readonly class BlockAssignment
{
    /** @param array<string,string> $blockerIdByAttackerId */
    public function __construct(public array $blockerIdByAttackerId) {}
}
