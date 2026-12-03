<?php

declare(strict_types=1);

namespace ArchIM\Product\Event;

use ArchIM\Product\ProductIdentifier;
use Ecotone\Modelling\Attribute\NamedEvent;

/** The draft was dropped without being published. */
#[NamedEvent(self::NAME)]
final readonly class DraftDiscarded
{
    public const string NAME = 'product.draft_discarded';

    public function __construct(
        public ProductIdentifier $productId,
        public \DateTimeImmutable $discardedAt,
    ) {}
}
