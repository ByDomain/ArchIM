<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Ordering\PublishedLanguage;

use Ecotone\Modelling\Attribute\TargetIdentifier;

/** A confirmed order loses a line only with a reason: the change must say why. */
final readonly class RemoveLine
{
    public function __construct(
        #[TargetIdentifier]
        public OrderId $orderId,
        public OrderLineId $lineId,
        public ?string $reason = null,
    ) {}
}
