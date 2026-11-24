<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Ordering\PublishedLanguage;

use ByDomain\ArchIM\Ordering\PublishedLanguage\Query\HasActiveOrderFor;
use ByDomain\ArchIM\Ordering\PublishedLanguage\Query\HasOrderFor;
use ByDomain\ArchIM\Ordering\PublishedLanguage\Query\LineSpecificationsForParty;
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

    #[BusinessMethod(self::HAS_ORDER_FOR)]
    public function hasOrderFor(#[Payload] HasOrderFor $query): bool;

    #[BusinessMethod(self::HAS_ACTIVE_ORDER_FOR)]
    public function hasActiveOrderFor(#[Payload] HasActiveOrderFor $query): bool;

    /** @return list<OrderLineSpecification> */
    #[BusinessMethod(self::LINE_SPECIFICATIONS_FOR_PARTY)]
    public function lineSpecificationsForParty(#[Payload] LineSpecificationsForParty $query): array;
}
