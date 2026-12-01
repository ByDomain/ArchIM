<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Catalog\ReadModel;

use ByDomain\ArchIM\Catalog\Entry\Channel;
use ByDomain\ArchIM\Catalog\PublishedLanguage\CatalogEntryId;

/** Whether the entry is complete for `channel` at the moment `at`. */
final readonly class FindCompleteness
{
    public function __construct(
        public CatalogEntryId $entryId,
        public Channel $channel,
        public \DateTimeImmutable $at,
    ) {}
}
