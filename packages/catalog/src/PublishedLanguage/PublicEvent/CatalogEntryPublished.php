<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Catalog\PublishedLanguage\PublicEvent;

use ByDomain\ArchIM\Messaging\FactOfAggregate;
use ByDomain\ArchIM\Messaging\PublicEvent;

/**
 * The entry `id` offers `product` (the `id` of Product's public events; the version of its definition valid at the
 * moment asked about) in `channels`, with a text per locale, from `validFrom` to `validTo` (both inclusive; null is
 * open), with open metadata.
 */
final readonly class CatalogEntryPublished implements PublicEvent
{
    use FactOfAggregate;

    public const string PUBLIC_NAME = 'public.catalog.catalog_entry_published';

    /**
     * @param list<string> $channels
     * @param list<array{locale: string, name: string, description: string}> $texts
     * @param list<array{key: string, value: string}> $metadata
     */
    public function __construct(
        public string $id,
        public int $version,
        public string $product,
        public array $channels,
        public array $texts,
        public ?\DateTimeImmutable $validFrom,
        public ?\DateTimeImmutable $validTo,
        public array $metadata,
    ) {}

    public static function publicName(): string
    {
        return self::PUBLIC_NAME;
    }
}
