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
 * changing it needs an upcaster for the events already stored. Dates are ISO 8601 with microseconds.
 */
final class DefinitionEventConverters
{
    public const string DATE_FORMAT = 'Y-m-d\TH:i:s.uP';

    #[Converter]
    public function fromDraftDefined(DraftDefined $event): array
    {
        return [
            'productId' => DefinitionShape::identifier($event->productId),
            'definition' => DefinitionShape::of($event->definition),
            'definedAt' => self::date($event->definedAt),
        ];
    }

    #[Converter]
    public function toDraftDefined(array $event): DraftDefined
    {
        return new DraftDefined(DefinitionShape::toIdentifier($event['productId']), DefinitionShape::toDefinition($event['definition']), self::toDate($event['definedAt']));
    }

    #[Converter]
    public function fromDraftDiscarded(DraftDiscarded $event): array
    {
        return ['productId' => DefinitionShape::identifier($event->productId), 'discardedAt' => self::date($event->discardedAt)];
    }

    #[Converter]
    public function toDraftDiscarded(array $event): DraftDiscarded
    {
        return new DraftDiscarded(DefinitionShape::toIdentifier($event['productId']), self::toDate($event['discardedAt']));
    }

    #[Converter]
    public function fromVersionPublished(VersionPublished $event): array
    {
        return [
            'productId' => DefinitionShape::identifier($event->productId),
            'versionNumber' => $event->versionNumber,
            'definition' => DefinitionShape::of($event->definition),
            'validFrom' => self::date($event->validFrom),
            'publishedAt' => self::date($event->publishedAt),
        ];
    }

    #[Converter]
    public function toVersionPublished(array $event): VersionPublished
    {
        return new VersionPublished(
            DefinitionShape::toIdentifier($event['productId']),
            $event['versionNumber'],
            DefinitionShape::toDefinition($event['definition']),
            self::toDate($event['validFrom']),
            self::toDate($event['publishedAt']),
        );
    }

    #[Converter]
    public function fromDefinitionWithdrawn(DefinitionWithdrawn $event): array
    {
        return [
            'productId' => DefinitionShape::identifier($event->productId),
            'kind' => $event->kind->value,
            'withdrawnFrom' => self::date($event->withdrawnFrom),
            'withdrawnAt' => self::date($event->withdrawnAt),
        ];
    }

    #[Converter]
    public function toDefinitionWithdrawn(array $event): DefinitionWithdrawn
    {
        return new DefinitionWithdrawn(
            DefinitionShape::toIdentifier($event['productId']),
            ProductKind::from($event['kind']),
            self::toDate($event['withdrawnFrom']),
            self::toDate($event['withdrawnAt']),
        );
    }

    public static function date(\DateTimeImmutable $date): string
    {
        return $date->format(self::DATE_FORMAT);
    }

    public static function toDate(string $date): \DateTimeImmutable
    {
        return \DateTimeImmutable::createFromFormat(self::DATE_FORMAT, $date) ?: throw new \InvalidArgumentException('Not a stored date: ' . $date);
    }
}
