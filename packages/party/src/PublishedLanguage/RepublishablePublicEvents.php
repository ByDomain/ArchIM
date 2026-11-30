<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\PublishedLanguage;

/**
 * The public events of Party a consumer deployed later may have re-published to it (ADR 0010), part of Party's
 * published language. Every public event of Party is a fact that builds state, so all of them may be re-published;
 * `ContractTest` keeps the list in step with the schemas.
 */
final class RepublishablePublicEvents
{
    public const array PUBLIC_EVENTS = [
        PublicEvent\PersonRegistered::PUBLIC_NAME,
        PublicEvent\OrganizationRegistered::PUBLIC_NAME,
        PublicEvent\PersonalDataUpdated::PUBLIC_NAME,
        PublicEvent\PersonalDataErased::PUBLIC_NAME,
        PublicEvent\OrganizationNameChanged::PUBLIC_NAME,
        PublicEvent\RoleAdded::PUBLIC_NAME,
        PublicEvent\RoleRemoved::PUBLIC_NAME,
        PublicEvent\RegisteredIdentifierAdded::PUBLIC_NAME,
        PublicEvent\RegisteredIdentifierRemoved::PUBLIC_NAME,
        PublicEvent\AddressDefined::PUBLIC_NAME,
        PublicEvent\AddressUpdated::PUBLIC_NAME,
        PublicEvent\AddressRemoved::PUBLIC_NAME,
        PublicEvent\CapabilityAdded::PUBLIC_NAME,
        PublicEvent\CapabilityInvalidated::PUBLIC_NAME,
        PublicEvent\RelationshipAdded::PUBLIC_NAME,
        PublicEvent\RelationshipInvalidated::PUBLIC_NAME,
    ];
}
