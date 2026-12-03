<?php

declare(strict_types=1);

namespace ArchIM\Product\PublishedLanguage\Command;

use ArchIM\Product\Product;
use ArchIM\Product\ProductIdentifier;
use Ecotone\Modelling\Attribute\TargetIdentifier;

/** Defines the draft of the definition `definition->id()`, replacing the current draft; creates the definition. */
final readonly class DefineDraft
{
    #[TargetIdentifier]
    public ProductIdentifier $productId;

    public function __construct(
        public Product $definition,
        public \DateTimeImmutable $definedAt,
    ) {
        $this->productId = $definition->id();
    }
}
