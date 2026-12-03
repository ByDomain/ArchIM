<?php

declare(strict_types=1);

namespace ArchIM\Product\PublishedLanguage\Command;

use ArchIM\Product\ProductIdentifier;
use Ecotone\Modelling\Attribute\TargetIdentifier;

/**
 * Publishes the draft as the next version, valid from `validFrom` (a business date, later than the `validFrom` of the
 * latest version) until the next version or the withdrawal.
 */
final readonly class PublishVersion
{
    public function __construct(
        #[TargetIdentifier]
        public ProductIdentifier $productId,
        public \DateTimeImmutable $validFrom,
        public \DateTimeImmutable $publishedAt,
    ) {}
}
