<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Catalog\PublishedLanguage\Command;

use ByDomain\ArchIM\Catalog\Entry\EntryContent;
use ByDomain\ArchIM\Catalog\PublishedLanguage\CatalogEntryId;
use ByDomain\ArchIM\Catalog\PublishedLanguage\ProductId;

/** A draft entry offering `product`, the version of its definition valid at the moment asked about. */
final readonly class CreateCatalogEntry
{
    public function __construct(
        public CatalogEntryId $entryId,
        public ProductId $product,
        public EntryContent $content,
        public \DateTimeImmutable $createdAt,
    ) {}
}
