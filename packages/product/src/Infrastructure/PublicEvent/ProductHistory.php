<?php

declare(strict_types=1);

namespace ArchIM\Product\Infrastructure\PublicEvent;

use ArchIM\Messaging\Republication\RepublishableHistory;
use ArchIM\Product\ProductDefinition;
use ArchIM\Product\ProductRelationship;
use ArchIM\Product\PublishedLanguage\RepublishablePublicEvents;

/**
 * Product's history for a consumer deployed after Product published, Catalog and Product attribution first of all
 * (ADR 0010): definitions first, then the relationships that refer to them. The runtime registers `republishable()` among the
 * `RepublishableHistories` of its kernel.
 */
final class ProductHistory
{
    public static function republishable(): RepublishableHistory
    {
        return new RepublishableHistory(
            [ProductDefinition::STREAM, ProductRelationship::STREAM],
            new ProductPublicEventTranslator(),
            RepublishablePublicEvents::PUBLIC_EVENTS,
        );
    }
}
