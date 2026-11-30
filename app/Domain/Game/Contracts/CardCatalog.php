<?php

namespace App\Domain\Game\Contracts;

use App\Domain\Catalog\Data\CardCatalogResult;
use App\Domain\Catalog\Data\CardReference;
use App\Domain\Game\Enums\GameFormat;

interface CardCatalog
{
    public function find(GameFormat $format, string $externalId): ?CardReference;

    /** @return list<CardReference> */
    public function search(GameFormat $format, string $name, ?string $edition = null, int $limit = 25): array;

    public function resolve(GameFormat $format, string $name, string $edition): CardCatalogResult;
}
