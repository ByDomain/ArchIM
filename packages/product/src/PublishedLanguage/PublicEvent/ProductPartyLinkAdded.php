<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\PublishedLanguage\PublicEvent;

use ByDomain\ArchIM\Messaging\FactOfAggregate;
use ByDomain\ArchIM\Messaging\PublicEvent;

/**
 * `party` is the `role` of `product` (manufacturer, brand owner, importer, …) from `validFrom` to `validTo` (both
 * inclusive; null is open). `role` is Product's vocabulary, not a role of the party in Party; `party` is the party id
 * from Party's public events. `id` is the link id; the product is a `{type, value}` identifier.
 */
final readonly class ProductPartyLinkAdded implements PublicEvent
{
    use FactOfAggregate;

    public const string PUBLIC_NAME = 'public.product.product_party_link_added';

    /** @param array{type: string, value: string} $product */
    public function __construct(
        public string $id,
        public int $version,
        public array $product,
        public string $role,
        public string $party,
        public ?\DateTimeImmutable $validFrom,
        public ?\DateTimeImmutable $validTo,
    ) {}

    public static function publicName(): string
    {
        return self::PUBLIC_NAME;
    }
}
