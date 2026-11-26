<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\PublishedLanguage\PublicEvent;

use ByDomain\ArchIM\Messaging\FactOfAggregate;
use ByDomain\ArchIM\Messaging\PublicEvent;

/**
 * `from TYPE to` holds from `validFrom` to `validTo` (both inclusive; null is open). `type` is from Product's closed
 * vocabulary; a symmetric type holds in both directions. `quantity` is the quantity of the component in one assembly
 * (`CONSISTS_OF` only, otherwise null). `id` is the relationship id; products are `{type, value}` identifiers.
 */
final readonly class ProductRelationshipAdded implements PublicEvent
{
    use FactOfAggregate;

    public const string PUBLIC_NAME = 'public.product.product_relationship_added';

    /**
     * @param array{type: string, value: string}                                  $from
     * @param array{type: string, value: string}                                  $to
     * @param array{amount: string, unit: array{symbol: string, name: string}}|null $quantity
     */
    public function __construct(
        public string $id,
        public int $version,
        public array $from,
        public string $type,
        public array $to,
        public bool $symmetric,
        public ?array $quantity,
        public ?\DateTimeImmutable $validFrom,
        public ?\DateTimeImmutable $validTo,
    ) {}

    public static function publicName(): string
    {
        return self::PUBLIC_NAME;
    }
}
