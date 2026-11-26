<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\PublishedLanguage\PublicEvent;

use ByDomain\ArchIM\Messaging\FactOfAggregate;
use ByDomain\ArchIM\Messaging\PublicEvent;

/** The relationship `id` holds no more after `validTo` (inclusive), for example because a product was withdrawn. */
final readonly class ProductRelationshipInvalidated implements PublicEvent
{
    use FactOfAggregate;

    public const string PUBLIC_NAME = 'public.product.product_relationship_invalidated';

    /**
     * @param array{type: string, value: string} $from
     * @param array{type: string, value: string} $to
     */
    public function __construct(
        public string $id,
        public int $version,
        public array $from,
        public string $type,
        public array $to,
        public \DateTimeImmutable $validTo,
    ) {}

    public static function publicName(): string
    {
        return self::PUBLIC_NAME;
    }
}
