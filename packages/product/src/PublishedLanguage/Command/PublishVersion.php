<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\PublishedLanguage\Command;

use ByDomain\ArchIM\Product\ProductIdentifier;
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
