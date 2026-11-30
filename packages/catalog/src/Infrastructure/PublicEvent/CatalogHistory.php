<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Catalog\Infrastructure\PublicEvent;

use ByDomain\ArchIM\Catalog\CatalogEntry;
use ByDomain\ArchIM\Catalog\CategoryTree;
use ByDomain\ArchIM\Catalog\PublishedLanguage\RepublishablePublicEvents;
use ByDomain\ArchIM\Messaging\Republication\RepublishableHistory;

/**
 * Catalog's history for a consumer deployed after Catalog published (ADR 0010), Syndication first of all. The runtime
 * registers `republishable()` as the `RepublishableHistory` service.
 */
final class CatalogHistory
{
    public static function republishable(): RepublishableHistory
    {
        return new RepublishableHistory([CategoryTree::STREAM, CatalogEntry::STREAM], new CatalogPublicEventTranslator(), RepublishablePublicEvents::PUBLIC_EVENTS);
    }
}
