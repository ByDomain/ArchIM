<?php

declare(strict_types=1);

namespace ArchIM\Product\PublishedLanguage\Command;

use ArchIM\Product\ProductIdentifier;
use Ecotone\Modelling\Attribute\TargetIdentifier;

final readonly class DiscardDraft
{
    public function __construct(
        #[TargetIdentifier]
        public ProductIdentifier $productId,
        public \DateTimeImmutable $discardedAt,
    ) {}
}
