<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\PublishedLanguage;

/**
 * The public events of Product a consumer deployed later may have re-published to it (ADR 0010), part of Product's
 * published language. Every public event of Product is a fact that builds state, so all of them may be re-published;
 * `ContractTest` keeps the list in step with the schemas.
 */
final class RepublishablePublicEvents
{
    public const array PUBLIC_EVENTS = [
        PublicEvent\ProductTypeVersionPublished::PUBLIC_NAME,
        PublicEvent\PackageTypeVersionPublished::PUBLIC_NAME,
        PublicEvent\ProductTypeWithdrawn::PUBLIC_NAME,
        PublicEvent\PackageTypeWithdrawn::PUBLIC_NAME,
        PublicEvent\ProductRelationshipAdded::PUBLIC_NAME,
        PublicEvent\ProductRelationshipInvalidated::PUBLIC_NAME,
        PublicEvent\ProductPartyLinkAdded::PUBLIC_NAME,
        PublicEvent\ProductPartyLinkInvalidated::PUBLIC_NAME,
    ];
}
