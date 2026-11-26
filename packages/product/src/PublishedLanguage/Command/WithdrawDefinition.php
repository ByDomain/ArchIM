<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\PublishedLanguage\Command;

use ByDomain\ArchIM\Product\ProductIdentifier;
use Ecotone\Modelling\Attribute\TargetIdentifier;

/** No version of the definition is valid from `withdrawnFrom` (a business date) on; final. */
final readonly class WithdrawDefinition
{
    public function __construct(
        #[TargetIdentifier]
        public ProductIdentifier $productId,
        public \DateTimeImmutable $withdrawnFrom,
        public \DateTimeImmutable $withdrawnAt,
    ) {}
}
