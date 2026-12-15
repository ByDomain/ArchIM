<?php

declare(strict_types=1);

namespace ArchIM\Ordering\PublishedLanguage;

use ArchIM\Ordering\PublishedLanguage\Query\FindOrders;
use ArchIM\Ordering\PublishedLanguage\Query\HasActiveOrderFor;
use ArchIM\Ordering\PublishedLanguage\Query\HasOrderFor;
use ArchIM\Ordering\PublishedLanguage\Query\LineSpecificationsForParty;
use Ecotone\Dbal\DbalTransaction\DbalTransaction;
use Ecotone\Messaging\Attribute\BusinessMethod;
use Ecotone\Messaging\Attribute\Parameter\Payload;

/**
 * Queries across orders, answered by `Infrastructure\ReadModel\DbalOrderQueries` from the stored orders. A gateway of
 * its own: `OrderGateway` works on one order and runs without a database in memory.
 */
#[DbalTransaction]
interface OrderQueriesGateway
{
    public const string HAS_ORDER_FOR = 'ordering.orders.has-order-for';
    public const string HAS_ACTIVE_ORDER_FOR = 'ordering.orders.has-active-order-for';
    public const string LINE_SPECIFICATIONS_FOR_PARTY = 'ordering.orders.line-specifications-for-party';

    public const string ORDER = 'ordering.orders.order';

    public const string FIND = 'ordering.orders.find';

    #[BusinessMethod(self::HAS_ORDER_FOR)]
    public function hasOrderFor(#[Payload] HasOrderFor $query): bool;

    #[BusinessMethod(self::HAS_ACTIVE_ORDER_FOR)]
    public function hasActiveOrderFor(#[Payload] HasActiveOrderFor $query): bool;

    /** @return list<OrderLineSpecification> */
    #[BusinessMethod(self::LINE_SPECIFICATIONS_FOR_PARTY)]
    public function lineSpecificationsForParty(#[Payload] LineSpecificationsForParty $query): array;

    /** The order as it stands, or null when there is none of this id. */
    #[BusinessMethod(self::ORDER)]
    public function order(#[Payload] OrderId $orderId): ?OrderSummary;

    /**
     * The orders matching the criteria, by their ids.
     *
     * @return list<OrderSummary>
     */
    #[BusinessMethod(self::FIND)]
    public function find(#[Payload] FindOrders $query): array;
}
