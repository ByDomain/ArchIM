<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Catalog\Event;

use ByDomain\ArchIM\Catalog\Entry\EntryContent;
use ByDomain\ArchIM\Catalog\PublishedLanguage\CatalogEntryId;
use ByDomain\ArchIM\Catalog\PublishedLanguage\ProductId;
use Ecotone\Modelling\Attribute\NamedEvent;

/** The entry is offered with this content, within its validity. */
#[NamedEvent(self::NAME)]
final readonly class CatalogEntryPublished
{
    public const string NAME = 'catalog.entry_published';

    public function __construct(
        public CatalogEntryId $entryId,
        public ProductId $product,
        public EntryContent $content,
        public \DateTimeImmutable $publishedAt,
    ) {}
}
