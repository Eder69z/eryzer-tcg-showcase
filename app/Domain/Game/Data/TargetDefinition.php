<?php

namespace App\Domain\Game\Data;

use App\Domain\Game\Enums\TargetControllerRelation;
use InvalidArgumentException;

final readonly class TargetDefinition
{
    /**
     * @param  list<string>  $zones
     * @param  list<string>  $cardTypes
     */
    public function __construct(
        public string $id,
        public int $minimum,
        public int $maximum,
        public array $zones,
        public array $cardTypes,
        public TargetControllerRelation $controllerRelation,
        public bool $publicInformationOnly = true,
    ) {
        if ($id === '' || $minimum < 0 || $maximum < $minimum || $zones === []) {
            throw new InvalidArgumentException('Invalid target definition.');
        }
    }
}
