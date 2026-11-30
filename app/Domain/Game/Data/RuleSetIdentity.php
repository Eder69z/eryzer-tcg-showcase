<?php

namespace App\Domain\Game\Data;

use App\Domain\Game\Enums\GameFormat;
use InvalidArgumentException;

final readonly class RuleSetIdentity
{
    public function __construct(
        public GameFormat $format,
        public string $revision,
        public string $corpusHash,
    ) {
        if ($revision === '') {
            throw new InvalidArgumentException('A ruleset revision is required.');
        }
        if (preg_match('/^[a-f0-9]{64}$/', $corpusHash) !== 1) {
            throw new InvalidArgumentException('A lowercase SHA-256 corpus hash is required.');
        }
    }

    /** @return array{format_code:string,revision:string,corpus_hash:string} */
    public function toArray(): array
    {
        return [
            'format_code' => $this->format->value,
            'revision' => $this->revision,
            'corpus_hash' => $this->corpusHash,
        ];
    }
}
