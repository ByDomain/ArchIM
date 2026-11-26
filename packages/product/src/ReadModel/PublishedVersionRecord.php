<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\ReadModel;

use ByDomain\ArchIM\Product\Product;
use ByDomain\ArchIM\Product\ProductKind;

/** A published version of a definition: valid from `validFrom` until `validTo` (exclusive; null while it is the latest). */
final readonly class PublishedVersionRecord
{
    public function __construct(
        public Product $definition,
        public ProductKind $kind,
        public int $versionNumber,
        public \DateTimeImmutable $validFrom,
        public ?\DateTimeImmutable $validTo,
        public \DateTimeImmutable $publishedAt,
    ) {}
}
