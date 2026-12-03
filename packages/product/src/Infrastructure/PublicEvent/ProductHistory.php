<?php

declare(strict_types=1);

namespace ArchIM\Product\Infrastructure\PublicEvent;

use ArchIM\Messaging\Republication\RepublishableHistory;
use ArchIM\Product\ProductDefinition;
use ArchIM\Product\ProductPartyLink;
use ArchIM\Product\ProductRelationship;
use ArchIM\Product\PublishedLanguage\RepublishablePublicEvents;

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
