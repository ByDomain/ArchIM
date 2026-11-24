<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Ordering\PublishedLanguage;

use Assert\Assertion;
use ByDomain\ArchIM\Messaging\Reply\ReplyTo;
use Ecotone\Modelling\Attribute\TargetIdentifier;

final readonly class CreateOrder
{
    /**
     * @param list<OrderLine> $orderLines
     * @param list<PartyInOrder> $parties
     * @param ?ReplyTo $replyTo where `OrderFinished` is sent when the order reaches a final state; none, no reply
     */
    public function __construct(
        #[TargetIdentifier]
        public OrderId $orderId,
        public array $orderLines,
        public array $parties,
        public string $processId,
        public ?ReplyTo $replyTo = null,
    ) {
        Assertion::allIsInstanceOf($orderLines, OrderLine::class);
        Assertion::allIsInstanceOf($parties, PartyInOrder::class);
        Assertion::notBlank(trim($processId), 'Process id must not be empty');
    }
}
