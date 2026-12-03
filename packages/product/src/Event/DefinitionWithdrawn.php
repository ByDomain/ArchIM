<?php

declare(strict_types=1);

namespace ArchIM\Product\Event;

use ArchIM\Product\ProductIdentifier;
use ArchIM\Product\ProductKind;
use Ecotone\Modelling\Attribute\NamedEvent;

/** No version of the definition is valid from `withdrawnFrom` on; the definition takes no more drafts. */
#[NamedEvent(self::NAME)]
final readonly class DefinitionWithdrawn
{
    public const string NAME = 'product.definition_withdrawn';

    public function __construct(
        public ProductIdentifier $productId,
        public ProductKind $kind,
        public \DateTimeImmutable $withdrawnFrom,
        public \DateTimeImmutable $withdrawnAt,
    ) {}
}
