<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\Infrastructure\PublicEvent;

use ByDomain\ArchIM\Messaging\Republication\RepublishableHistory;
use ByDomain\ArchIM\Product\ProductDefinition;
use ByDomain\ArchIM\Product\ProductPartyLink;
use ByDomain\ArchIM\Product\ProductRelationship;
use ByDomain\ArchIM\Product\PublishedLanguage\RepublishablePublicEvents;

/**
 * Product's history for a consumer deployed after Product published, Catalog first of all (ADR 0010): definitions
 * first, then the relationships and the links that refer to them. The runtime registers `republishable()` as the
 * `RepublishableHistory` service.
 */
final class ProductHistory
{
    public static function republishable(): RepublishableHistory
    {
        return new RepublishableHistory(
            [ProductDefinition::STREAM, ProductRelationship::STREAM, ProductPartyLink::STREAM],
            new ProductPublicEventTranslator(),
            RepublishablePublicEvents::PUBLIC_EVENTS,
        );
    }
}
