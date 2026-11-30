<?php

namespace App\Domain\Game\Rules;

use App\Domain\Game\Data\CombatDestructionResult;
use InvalidArgumentException;

final class CombatDestructionResolver
{
    /**
     * @param  list<string>  $candidateInstanceIds
     * @param  list<string>  $indestructibleInstanceIds
     * @param  list<array{id:string,target_instance_id:string}>  $preventions
     */
    public function resolve(array $candidateInstanceIds, array $indestructibleInstanceIds, array $preventions): CombatDestructionResult
    {
        if (count($candidateInstanceIds) !== count(array_unique($candidateInstanceIds))
            || count($indestructibleInstanceIds) !== count(array_unique($indestructibleInstanceIds))) {
            throw new InvalidArgumentException('Combat destruction identities must be unique.');
        }

        $preventionByTarget = [];
        foreach ($preventions as $prevention) {
            $id = (string) ($prevention['id'] ?? '');
            $target = (string) ($prevention['target_instance_id'] ?? '');
            if ($id === '' || $target === '') {
                throw new InvalidArgumentException('Destruction prevention requires identity and target.');
            }
            if (isset($preventionByTarget[$target])) {
                throw new InvalidArgumentException('Only one prevention can be consumed for the same destruction.');
            }
            $preventionByTarget[$target] = $id;
        }

        $destroyed = [];
        $prevented = [];
        $consumed = [];
        foreach ($candidateInstanceIds as $candidateId) {
            if (in_array($candidateId, $indestructibleInstanceIds, true)) {
                $prevented[$candidateId] = 'indestructible';

                continue;
            }
            if (isset($preventionByTarget[$candidateId])) {
                $prevented[$candidateId] = 'prevention';
                $consumed[] = $preventionByTarget[$candidateId];

                continue;
            }
            $destroyed[] = $candidateId;
        }

        return new CombatDestructionResult($destroyed, $prevented, $consumed);
    }
}
