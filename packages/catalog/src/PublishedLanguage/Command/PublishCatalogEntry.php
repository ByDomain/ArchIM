<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Catalog\PublishedLanguage\Command;

use ByDomain\ArchIM\Catalog\PublishedLanguage\CatalogEntryId;
use Ecotone\Modelling\Attribute\TargetIdentifier;

final readonly class PublishCatalogEntry
{
    public function __construct(
        #[TargetIdentifier]
        public CatalogEntryId $entryId,
        public \DateTimeImmutable $publishedAt,
    ) {}
}
