<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Ordering\Event;

use ByDomain\ArchIM\Messaging\Reply\ReplyTo;
use ByDomain\ArchIM\Ordering\PublishedLanguage\OrderId;
use ByDomain\ArchIM\Ordering\PublishedLanguage\OrderLine;
use ByDomain\ArchIM\Ordering\PublishedLanguage\OrderParties;
use Ecotone\Modelling\Attribute\NamedEvent;

/** The original intent: what was ordered, by whom, for which process; later changes never overwrite it. */
#[NamedEvent(self::NAME)]
final readonly class OrderPlaced
{
    public const string NAME = 'ordering.order_placed';

    /** @param list<OrderLine> $lines */
    public function __construct(
        public OrderId $orderId,
        public string $processId,
        public OrderParties $parties,
        public array $lines,
        public ?ReplyTo $replyTo,
    ) {}
}
