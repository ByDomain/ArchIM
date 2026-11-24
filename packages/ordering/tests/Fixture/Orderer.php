<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Ordering\Fixture;

use ByDomain\ArchIM\Ordering\PublishedLanguage\OrderFinished;
use Ecotone\Modelling\Attribute\Aggregate;
use Ecotone\Modelling\Attribute\CommandHandler;
use Ecotone\Modelling\Attribute\Identifier;

/** An orderer in the same deployment: a process aggregate waiting for `OrderFinished`. */
#[Aggregate]
final class Orderer
{
    public const string ORDER_FINISHED = 'fixture.orderer.order_finished';

    /** @var list<OrderFinished> */
    private array $replies = [];

    public function __construct(#[Identifier] private string $ordererId) {}

    #[CommandHandler(self::ORDER_FINISHED)]
    public function orderFinished(OrderFinished $reply): void
    {
        $this->replies[] = $reply;
    }

    /** @return list<OrderFinished> */
    public function replies(): array
    {
        return $this->replies;
    }
}
