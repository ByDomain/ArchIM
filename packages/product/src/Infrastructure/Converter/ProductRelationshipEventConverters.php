<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\Infrastructure\Converter;

use ByDomain\ArchIM\Product\Event\ProductRelationshipAdded;
use ByDomain\ArchIM\Product\Event\ProductRelationshipInvalidated;
use ByDomain\ArchIM\Product\PublishedLanguage\Command\InvalidateProductRelationship;
use ByDomain\ArchIM\Product\PublishedLanguage\ProductRelationshipId;
use ByDomain\ArchIM\Product\Relationship\ProductRelationshipType;
use Ecotone\Messaging\Attribute\Converter;

/**
 * Hand-written converters of the events of the `product_relationship` stream for the event store, in the shape
 * described by `StoredValues`; changing it needs an upcaster for the events already stored. Also the shape of
 * `InvalidateProductRelationship` on the `product.housekeeping` channel.
 */
final class ProductRelationshipEventConverters
{
    #[Converter]
    public function fromProductRelationshipAdded(ProductRelationshipAdded $event): array
    {
        return [
            'relationshipId' => (string) $event->relationshipId,
            'from' => DefinitionShape::identifier($event->from),
            'to' => DefinitionShape::identifier($event->to),
            'type' => $event->type->value,
            'quantity' => StoredValues::quantity($event->quantity),
            'validity' => StoredValues::validity($event->validity),
            'addedAt' => StoredValues::date($event->addedAt),
        ];
    }

    #[Converter]
    public function toProductRelationshipAdded(array $event): ProductRelationshipAdded
    {
        return new ProductRelationshipAdded(
            ProductRelationshipId::ofString($event['relationshipId']),
            DefinitionShape::toIdentifier($event['from']),
            DefinitionShape::toIdentifier($event['to']),
            ProductRelationshipType::from($event['type']),
            StoredValues::toQuantity($event['quantity']),
            StoredValues::toValidity($event['validity']),
            StoredValues::toDate($event['addedAt']),
        );
    }

    #[Converter]
    public function fromProductRelationshipInvalidated(ProductRelationshipInvalidated $event): array
    {
        return [
            'relationshipId' => (string) $event->relationshipId,
            'from' => DefinitionShape::identifier($event->from),
            'to' => DefinitionShape::identifier($event->to),
            'type' => $event->type->value,
            'validTo' => StoredValues::date($event->validTo),
            'invalidatedAt' => StoredValues::date($event->invalidatedAt),
        ];
    }

    #[Converter]
    public function toProductRelationshipInvalidated(array $event): ProductRelationshipInvalidated
    {
        return new ProductRelationshipInvalidated(
            ProductRelationshipId::ofString($event['relationshipId']),
            DefinitionShape::toIdentifier($event['from']),
            DefinitionShape::toIdentifier($event['to']),
            ProductRelationshipType::from($event['type']),
            StoredValues::toDate($event['validTo']),
            StoredValues::toDate($event['invalidatedAt']),
        );
    }

    #[Converter]
    public function fromInvalidateProductRelationship(InvalidateProductRelationship $command): array
    {
        return [
            'relationshipId' => (string) $command->relationshipId,
            'validTo' => StoredValues::date($command->validTo),
            'invalidatedAt' => StoredValues::date($command->invalidatedAt),
        ];
    }

    #[Converter]
    public function toInvalidateProductRelationship(array $command): InvalidateProductRelationship
    {
        return new InvalidateProductRelationship(ProductRelationshipId::ofString($command['relationshipId']), StoredValues::toDate($command['validTo']), StoredValues::toDate($command['invalidatedAt']));
    }
}
