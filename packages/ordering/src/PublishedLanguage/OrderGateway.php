<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Ordering\PublishedLanguage;

use Ecotone\Dbal\DbalTransaction\DbalTransaction;
use Ecotone\Messaging\Attribute\BusinessMethod;
use Ecotone\Messaging\Attribute\Parameter\Payload;
use Ecotone\Modelling\Attribute\Identifier;

/**
 * Entry point of Ordering in its own deployment (HTTP controllers, local fulfillers, tests).
 *
 * A gateway call does not go through the command bus, so `withTransactionOnCommandBus` does not cover it:
 * `#[DbalTransaction]` makes the order, its outbox rows and its reply one transaction.
 */
#[DbalTransaction]
interface OrderGateway
{
    public const string CREATE = 'ordering.order.create';
    public const string ADD_LINE = 'ordering.order.add-line';
    public const string REMOVE_LINE = 'ordering.order.remove-line';
    public const string CONFIRM = 'ordering.order.confirm';
    public const string CANCEL = 'ordering.order.cancel';
    public const string UPDATE_FULFILLMENT_STATE = 'ordering.order.update-fulfillment-state';
    public const string STATE = 'ordering.order.state';
    public const string LINES = 'ordering.order.lines';
    public const string PARTIES = 'ordering.order.parties';
    public const string LINE_PARTIES = 'ordering.order.line-parties';


    #[BusinessMethod(self::CREATE)]
    public function createOrder(#[Payload] CreateOrder $command): void;

    #[BusinessMethod(self::ADD_LINE)]
    public function addLine(#[Payload] AddLine $command): void;

    #[BusinessMethod(self::REMOVE_LINE)]
    public function removeLine(#[Payload] RemoveLine $command): void;

    #[BusinessMethod(self::CONFIRM)]
    public function confirm(#[Identifier] OrderId $orderId): void;

    #[BusinessMethod(self::CANCEL)]
    public function cancel(#[Identifier] OrderId $orderId): void;

    #[BusinessMethod(self::UPDATE_FULFILLMENT_STATE)]
    public function updateFulfillmentState(#[Payload] UpdateFulfillmentState $command): void;

    #[BusinessMethod(self::STATE)]
    public function stateOf(#[Identifier] OrderId $orderId): OrderState;

    /** @return list<OrderLine> */
    #[BusinessMethod(self::LINES)]
    public function linesOf(#[Identifier] OrderId $orderId): array;

    #[BusinessMethod(self::PARTIES)]
    public function partiesOf(#[Identifier] OrderId $orderId): OrderParties;

    /** Parties of a line: the order's parties, with the roles the line defines itself taken over by the line's parties. */
    #[BusinessMethod(self::LINE_PARTIES)]
    public function linePartiesOf(#[Payload] LinePartiesOf $query): OrderParties;

}
