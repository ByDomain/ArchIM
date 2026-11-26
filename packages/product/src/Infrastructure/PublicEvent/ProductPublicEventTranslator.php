<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\Infrastructure\PublicEvent;

use ByDomain\ArchIM\Messaging\SourceEvent;
use ByDomain\ArchIM\Product\Event;
use ByDomain\ArchIM\Product\Infrastructure\Converter\DefinitionShape;
use ByDomain\ArchIM\Product\ProductKind;
use ByDomain\ArchIM\Product\PublishedLanguage\PublicEvent;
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
}
