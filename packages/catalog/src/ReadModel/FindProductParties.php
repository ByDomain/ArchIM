<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Catalog\ReadModel;

use ByDomain\ArchIM\Catalog\PublishedLanguage\ProductId;

/** The parties behind `product` at the moment `at`, in their roles, with their names then. */
final readonly class FindProductParties
{
    public function __construct(
        public ProductId $product,
        public \DateTimeImmutable $at,
    ) {}
}
