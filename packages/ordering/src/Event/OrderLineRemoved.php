<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Ordering\Event;

use ByDomain\ArchIM\Ordering\PublishedLanguage\OrderId;
use ByDomain\ArchIM\Ordering\PublishedLanguage\OrderLineId;
use Ecotone\Modelling\Attribute\NamedEvent;

#[NamedEvent(self::NAME)]
final readonly class OrderLineRemoved
{
    public const string NAME = 'ordering.order_line_removed';

    /** @param bool $afterConfirmation the fulfiller already knows the line and must learn that it is gone */
    public function __construct(
        public OrderId $orderId,
        public string $processId,
        public OrderLineId $lineId,
        public ?string $reason,
        public bool $afterConfirmation,
    ) {}
}
