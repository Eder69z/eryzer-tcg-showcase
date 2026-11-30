<?php

namespace App\Domain\Game\Data;

final readonly class OperationResolution
{
    public function __construct(
        public int $requested,
        public int $available,
        public int $applied,
        public bool $complete,
    ) {}
}
