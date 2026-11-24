<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Ordering\PublishedLanguage;

use Ecotone\Modelling\Attribute\TargetIdentifier;

final readonly class LinePartiesOf
{
    public function __construct(
        #[TargetIdentifier]
        public OrderId $orderId,
        public OrderLineId $lineId,
    ) {}
}
