<?php

namespace App\Domain\Game;

final class GameEngineVersion
{
    public const ASSISTED_V1 = 'assisted-1';

    public const MOTOR_V1 = 'motor-v1';

    public static function supportsReplay(string $version): bool
    {
        return in_array($version, [self::ASSISTED_V1, self::MOTOR_V1], true);
    }
}
