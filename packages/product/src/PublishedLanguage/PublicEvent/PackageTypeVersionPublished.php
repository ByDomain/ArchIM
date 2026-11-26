<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\PublishedLanguage\PublicEvent;

use ByDomain\ArchIM\Messaging\FactOfAggregate;
use ByDomain\ArchIM\Messaging\PublicEvent;

/**
 * A version of a package type definition was published. It is valid from `validFrom` until the `validFrom` of the next
 * published version or the withdrawal of the definition (exclusive), and never changes. `definition` carries the whole definition
 * (`product.definitions.json`), so consumers do not call back. `id` is the product identifier.
 */
final readonly class PackageTypeVersionPublished implements PublicEvent
{
    use FactOfAggregate;

    public const string PUBLIC_NAME = 'public.product.package_type_version_published';

    /** @param array<string, mixed> $definition */
    public function __construct(
        public string $id,
        public int $version,
        public int $versionNumber,
        public \DateTimeImmutable $validFrom,
        public array $definition,
    ) {}

    public static function publicName(): string
    {
        return self::PUBLIC_NAME;
    }
}
