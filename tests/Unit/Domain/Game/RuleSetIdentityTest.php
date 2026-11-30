<?php

namespace Tests\Unit\Domain\Game;

use App\Domain\Game\Data\RuleSetIdentity;
use App\Domain\Game\Enums\GameFormat;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class RuleSetIdentityTest extends TestCase
{
    public function test_serializes_a_stable_identity(): void
    {
        $identity = new RuleSetIdentity(GameFormat::Imperio, 'IMP-RULES-1', str_repeat('a', 64));

        self::assertSame([
            'format_code' => 'imperio',
            'revision' => 'IMP-RULES-1',
            'corpus_hash' => str_repeat('a', 64),
        ], $identity->toArray());
    }

    public function test_rejects_a_non_sha256_corpus_identity(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new RuleSetIdentity(GameFormat::Imperio, 'IMP-RULES-1', 'not-a-hash');
    }
}
