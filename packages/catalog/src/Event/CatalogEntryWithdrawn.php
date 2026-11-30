<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Catalog\Event;

use ByDomain\ArchIM\Catalog\Entry\WithdrawalReason;
use ByDomain\ArchIM\Catalog\PublishedLanguage\CatalogEntryId;
use ByDomain\ArchIM\Catalog\PublishedLanguage\ProductId;
use Ecotone\Modelling\Attribute\NamedEvent;

/** Not offered from `withdrawnFrom` on; `wasPublished` tells whether it had been offered at all. */
#[NamedEvent(self::NAME)]
final readonly class CatalogEntryWithdrawn
{
    public const string NAME = 'catalog.entry_withdrawn';

    public function __construct(
        public CatalogEntryId $entryId,
        public ProductId $product,
        public \DateTimeImmutable $withdrawnFrom,
        public WithdrawalReason $reason,
        public bool $wasPublished,
        public \DateTimeImmutable $withdrawnAt,
    ) {}
}
