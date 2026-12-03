<?php

declare(strict_types=1);

namespace ArchIM\Product\Event;

use ArchIM\Product\Product;
use ArchIM\Product\ProductIdentifier;
use Ecotone\Modelling\Attribute\NamedEvent;

/** The draft became the published version `versionNumber`, valid from `validFrom` until the next version's `validFrom` or the withdrawal. A published version never changes. */
#[NamedEvent(self::NAME)]
final readonly class VersionPublished
{
    public const string NAME = 'product.version_published';

    public function __construct(
        public ProductIdentifier $productId,
        public int $versionNumber,
        public Product $definition,
        public \DateTimeImmutable $validFrom,
        public \DateTimeImmutable $publishedAt,
    ) {}
}
