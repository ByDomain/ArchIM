<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\PublishedLanguage\Command;

use ByDomain\ArchIM\Product\ProductIdentifier;
use Ecotone\Modelling\Attribute\TargetIdentifier;

final readonly class DiscardDraft
{
    public function __construct(
        #[TargetIdentifier]
        public ProductIdentifier $productId,
        public \DateTimeImmutable $discardedAt,
    ) {}
}
