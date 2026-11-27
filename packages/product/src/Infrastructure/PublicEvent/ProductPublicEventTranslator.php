<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\Infrastructure\PublicEvent;

use ByDomain\ArchIM\Messaging\SourceEvent;
use ByDomain\ArchIM\Product\Event;
use ByDomain\ArchIM\Product\Infrastructure\Converter\DefinitionShape;
use ByDomain\ArchIM\Product\ProductKind;
use ByDomain\ArchIM\Product\PublishedLanguage\PublicEvent;
use ByDomain\ArchIM\Validity;
use Ecotone\Messaging\Attribute\Parameter\Reference;
use Ecotone\Modelling\Attribute\EventHandler;
use Ecotone\Modelling\EventBus;

/** Translates Product's private events into its public events, inside the command transaction. Drafts are not published. */
final class ProductPublicEventTranslator
{
    #[EventHandler(listenTo: Event\VersionPublished::NAME, endpointId: 'product.public_event.version_published')]
    public function versionPublished(Event\VersionPublished $event, array $metadata, #[Reference] EventBus $eventBus): void
    {
        $source = SourceEvent::fromMetadata($metadata);
        $definition = DefinitionShape::of($event->definition);

        $eventBus->publish(
            match (ProductKind::of($event->definition)) {
                ProductKind::PRODUCT_TYPE => new PublicEvent\ProductTypeVersionPublished($source->aggregateId, $source->version, $event->versionNumber, $event->validFrom, $definition),
                ProductKind::PACKAGE_TYPE => new PublicEvent\PackageTypeVersionPublished($source->aggregateId, $source->version, $event->versionNumber, $event->validFrom, $definition),
            },
            metadata: $source->publicMetadata(),
        );
    }

    #[EventHandler(listenTo: Event\DefinitionWithdrawn::NAME, endpointId: 'product.public_event.definition_withdrawn')]
    public function definitionWithdrawn(Event\DefinitionWithdrawn $event, array $metadata, #[Reference] EventBus $eventBus): void
    {
        $source = SourceEvent::fromMetadata($metadata);

        $eventBus->publish(
            match ($event->kind) {
                ProductKind::PRODUCT_TYPE => new PublicEvent\ProductTypeWithdrawn($source->aggregateId, $source->version, $event->withdrawnFrom),
                ProductKind::PACKAGE_TYPE => new PublicEvent\PackageTypeWithdrawn($source->aggregateId, $source->version, $event->withdrawnFrom),
            },
            metadata: $source->publicMetadata(),
        );
    }

    #[EventHandler(listenTo: Event\ProductRelationshipAdded::NAME, endpointId: 'product.public_event.relationship_added')]
    public function relationshipAdded(Event\ProductRelationshipAdded $event, array $metadata, #[Reference] EventBus $eventBus): void
    {
        $source = SourceEvent::fromMetadata($metadata);
        $always = Validity::always();

        $eventBus->publish(
            new PublicEvent\ProductRelationshipAdded(
                id: $source->aggregateId,
                version: $source->version,
                from: DefinitionShape::identifier($event->from),
                type: $event->type->value,
                to: DefinitionShape::identifier($event->to),
                symmetric: $event->type->isSymmetric(),
                quantity: $event->quantity?->toArray(),
                validFrom: $event->validity->validFrom == $always->validFrom ? null : $event->validity->validFrom,
                validTo: $event->validity->validTo == $always->validTo ? null : $event->validity->validTo,
            ),
            metadata: $source->publicMetadata(),
        );
    }

    #[EventHandler(listenTo: Event\ProductRelationshipInvalidated::NAME, endpointId: 'product.public_event.relationship_invalidated')]
    public function relationshipInvalidated(Event\ProductRelationshipInvalidated $event, array $metadata, #[Reference] EventBus $eventBus): void
    {
        $source = SourceEvent::fromMetadata($metadata);

        $eventBus->publish(
            new PublicEvent\ProductRelationshipInvalidated($source->aggregateId, $source->version, DefinitionShape::identifier($event->from), $event->type->value, DefinitionShape::identifier($event->to), $event->validTo),
            metadata: $source->publicMetadata(),
        );
    }

    #[EventHandler(listenTo: Event\ProductPartyLinkAdded::NAME, endpointId: 'product.public_event.party_link_added')]
    public function partyLinkAdded(Event\ProductPartyLinkAdded $event, array $metadata, #[Reference] EventBus $eventBus): void
    {
        $source = SourceEvent::fromMetadata($metadata);
        $always = Validity::always();

        $eventBus->publish(
            new PublicEvent\ProductPartyLinkAdded(
                id: $source->aggregateId,
                version: $source->version,
                product: DefinitionShape::identifier($event->product),
                role: $event->role->name,
                party: (string) $event->party,
                validFrom: $event->validity->validFrom == $always->validFrom ? null : $event->validity->validFrom,
                validTo: $event->validity->validTo == $always->validTo ? null : $event->validity->validTo,
            ),
            metadata: $source->publicMetadata(),
        );
    }

    #[EventHandler(listenTo: Event\ProductPartyLinkInvalidated::NAME, endpointId: 'product.public_event.party_link_invalidated')]
    public function partyLinkInvalidated(Event\ProductPartyLinkInvalidated $event, array $metadata, #[Reference] EventBus $eventBus): void
    {
        $source = SourceEvent::fromMetadata($metadata);

        $eventBus->publish(
            new PublicEvent\ProductPartyLinkInvalidated($source->aggregateId, $source->version, DefinitionShape::identifier($event->product), $event->role->name, (string) $event->party, $event->validTo),
            metadata: $source->publicMetadata(),
        );
    }
}
