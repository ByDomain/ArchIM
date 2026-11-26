<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\PublishedLanguage\PublicEvent;

use ByDomain\ArchIM\Messaging\FactOfAggregate;
use ByDomain\ArchIM\Messaging\PublicEvent;

/** No version of a package type definition is valid from `withdrawnFrom` on; the withdrawal is final. `id` is the product identifier. */
final readonly class PackageTypeWithdrawn implements PublicEvent
{
    use FactOfAggregate;

    public const string PUBLIC_NAME = 'public.product.package_type_withdrawn';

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
