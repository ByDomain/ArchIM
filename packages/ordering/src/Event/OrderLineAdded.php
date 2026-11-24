<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Ordering\Event;

use ByDomain\ArchIM\Ordering\PublishedLanguage\OrderId;
use ByDomain\ArchIM\Ordering\PublishedLanguage\OrderLine;
use Ecotone\Modelling\Attribute\NamedEvent;

#[NamedEvent(self::NAME)]
final readonly class OrderLineAdded
{
    public const string NAME = 'ordering.order_line_added';

    public function __construct(
        public OrderId $orderId,
        public OrderLine $line,
        public ?string $reason,
    ) {}
}
