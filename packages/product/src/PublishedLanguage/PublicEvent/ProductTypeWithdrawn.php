<?php

declare(strict_types=1);

namespace ArchIM\Product\PublishedLanguage\PublicEvent;

use ArchIM\Messaging\FactOfAggregate;
use ArchIM\Messaging\PublicEvent;

/** No version of a product type definition is valid from `withdrawnFrom` on; the withdrawal is final. `id` is the product identifier. */
final readonly class ProductTypeWithdrawn implements PublicEvent
{
    use FactOfAggregate;

    public const string PUBLIC_NAME = 'public.product.product_type_withdrawn';

    public function __construct(
        public string $id,
        public int $version,
        public \DateTimeImmutable $withdrawnFrom,
    ) {}

    public static function publicName(): string
    {
        return self::PUBLIC_NAME;
    }
}
