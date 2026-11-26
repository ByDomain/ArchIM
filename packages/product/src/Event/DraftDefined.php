<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\Event;

use ByDomain\ArchIM\Product\Product;
use ByDomain\ArchIM\Product\ProductIdentifier;
use Ecotone\Modelling\Attribute\NamedEvent;

/** A draft of the definition was defined or replaced; there is at most one draft at a time. */
#[NamedEvent(self::NAME)]
final readonly class DraftDefined
{
    public const string NAME = 'product.draft_defined';

    public function __construct(
        public ProductIdentifier $productId,
        public Product $definition,
        public \DateTimeImmutable $definedAt,
    ) {}
}
