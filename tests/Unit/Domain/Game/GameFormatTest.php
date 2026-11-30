<?php

namespace Tests\Unit\Domain\Game;

use App\Domain\Game\Enums\GameFormat;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class GameFormatTest extends TestCase
{
    #[DataProvider('formats')]
    public function test_exposes_one_canonical_code_label_and_source_block(
        GameFormat $format,
        string $code,
        string $label,
        string $sourceBlock,
    ): void {
        self::assertSame($code, $format->value);
        self::assertSame($label, $format->label());
        self::assertSame($sourceBlock, $format->sourceBlock());
        self::assertSame($format, GameFormat::from($code));
    }

    public static function formats(): array
    {
        return [
            'Imperio' => [GameFormat::Imperio, 'imperio', 'Imperio', 'IMP'],
            'Furia Extendido' => [GameFormat::FuriaExtendido, 'furia_extendido', 'Furia Extendido', 'FX'],
        ];
    }
}
