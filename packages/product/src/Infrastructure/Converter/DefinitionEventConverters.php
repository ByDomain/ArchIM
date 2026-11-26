<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\Infrastructure\Converter;

use ByDomain\ArchIM\Product\Event\DefinitionWithdrawn;
use ByDomain\ArchIM\Product\Event\DraftDefined;
use ByDomain\ArchIM\Product\Event\DraftDiscarded;
use ByDomain\ArchIM\Product\Event\VersionPublished;
use ByDomain\ArchIM\Product\ProductKind;
use Ecotone\Messaging\Attribute\Converter;

/**
 * Hand-written converters of the events of the `product_definition` stream for the event store. Definitions are stored
 * in their published shape (`DefinitionShape`), so the stored shape changes only together with the published language;
 * changing it needs an upcaster for the events already stored. Values are stored as described by `StoredValues`.
 */
final class DefinitionEventConverters
{
    #[Converter]
    public function fromDraftDefined(DraftDefined $event): array
    {
        return [
            'productId' => DefinitionShape::identifier($event->productId),
            'definition' => DefinitionShape::of($event->definition),
            'definedAt' => StoredValues::date($event->definedAt),
        ];
    }

    #[Converter]
    public function toDraftDefined(array $event): DraftDefined
    {
        return new DraftDefined(DefinitionShape::toIdentifier($event['productId']), DefinitionShape::toDefinition($event['definition']), StoredValues::toDate($event['definedAt']));
    }

    #[Converter]
    public function fromDraftDiscarded(DraftDiscarded $event): array
    {
        return ['productId' => DefinitionShape::identifier($event->productId), 'discardedAt' => StoredValues::date($event->discardedAt)];
    }

    #[Converter]
    public function toDraftDiscarded(array $event): DraftDiscarded
    {
        return new DraftDiscarded(DefinitionShape::toIdentifier($event['productId']), StoredValues::toDate($event['discardedAt']));
    }

    #[Converter]
    public function fromVersionPublished(VersionPublished $event): array
    {
        return [
            'productId' => DefinitionShape::identifier($event->productId),
            'versionNumber' => $event->versionNumber,
            'definition' => DefinitionShape::of($event->definition),
            'validFrom' => StoredValues::date($event->validFrom),
            'publishedAt' => StoredValues::date($event->publishedAt),
        ];
    }

    #[Converter]
    public function toVersionPublished(array $event): VersionPublished
    {
        return new VersionPublished(
            DefinitionShape::toIdentifier($event['productId']),
            $event['versionNumber'],
            DefinitionShape::toDefinition($event['definition']),
            StoredValues::toDate($event['validFrom']),
            StoredValues::toDate($event['publishedAt']),
        );
    }

    #[Converter]
    public function fromDefinitionWithdrawn(DefinitionWithdrawn $event): array
    {
        return [
            'productId' => DefinitionShape::identifier($event->productId),
            'kind' => $event->kind->value,
            'withdrawnFrom' => StoredValues::date($event->withdrawnFrom),
            'withdrawnAt' => StoredValues::date($event->withdrawnAt),
        ];
    }

    #[Converter]
    public function toDefinitionWithdrawn(array $event): DefinitionWithdrawn
    {
        return new DefinitionWithdrawn(
            DefinitionShape::toIdentifier($event['productId']),
            ProductKind::from($event['kind']),
            StoredValues::toDate($event['withdrawnFrom']),
            StoredValues::toDate($event['withdrawnAt']),
        );
    }
}
