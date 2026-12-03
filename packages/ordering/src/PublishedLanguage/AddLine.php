<?php

declare(strict_types=1);

namespace ArchIM\Ordering\PublishedLanguage;

use Ecotone\Modelling\Attribute\TargetIdentifier;

final readonly class AddLine
{
    public function __construct(
        #[TargetIdentifier]
        public OrderId $orderId,
        public OrderLine $line,
        public ?string $reason = null,
    ) {}
}
