<?php

namespace App\Domain\Game\Data;

final readonly class TriggerOrderingPlan
{
    /**
     * @param  list<array{controller_player_id:string,trigger_ids:list<string>,requires_choice:bool}>  $controllerGroups
     */
    public function __construct(public array $controllerGroups) {}
}
