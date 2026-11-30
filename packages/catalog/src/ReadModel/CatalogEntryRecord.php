<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Catalog\ReadModel;

use ByDomain\ArchIM\Catalog\PublishedLanguage\CatalogEntryId;
use ByDomain\ArchIM\Catalog\PublishedLanguage\ProductId;
use ByDomain\ArchIM\Validity;

/** A catalog entry as read: `status` is `draft`, `published` or `withdrawn` (withdrawn from `withdrawnFrom` on). */
final readonly class CatalogEntryRecord
{
    /** @param list<string> $channels */
    public function __construct(
        public CatalogEntryId $entryId,
        public ProductId $product,
        public string $status,
        public array $channels,
        public Validity $validity,
        public ?\DateTimeImmutable $withdrawnFrom,
    ) {}
}
