<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Ordering\Infrastructure\ReadModel;

use ByDomain\ArchIM\Ordering\PublishedLanguage\OrderLineSpecification;
use ByDomain\ArchIM\Ordering\PublishedLanguage\OrderQueriesGateway;
use ByDomain\ArchIM\Ordering\PublishedLanguage\OrderStatuses;
use ByDomain\ArchIM\Ordering\PublishedLanguage\Query\HasActiveOrderFor;
use ByDomain\ArchIM\Ordering\PublishedLanguage\Query\HasOrderFor;
use ByDomain\ArchIM\Ordering\PublishedLanguage\Query\LineSpecificationsForParty;
use ByDomain\ArchIM\Ordering\PublishedLanguage\RoleInOrder;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Ecotone\Dbal\DbalReconnectableConnectionFactory;
use Ecotone\Enqueue\CachedConnectionFactory;
use Ecotone\Messaging\Attribute\Parameter\Payload;
use Ecotone\Modelling\Attribute\QueryHandler;
use Enqueue\Dbal\DbalContext;
use Interop\Queue\ConnectionFactory;

/**
 * Queries across orders, answered from the `OrdersProjection` table (JSONB containment, GIN indexes). The projection is
 * synchronous and writes in the command's transaction, so the answers are consistent with the orders.
 *
 * Parties are matched at order level only: line-level parties do not count.
 */
final readonly class DbalOrderQueries
{
    /** Use the very `DbalConnectionFactory` service Ecotone uses, as for `OrdersProjection`. */
    public function __construct(private ConnectionFactory $connectionFactory) {}

    #[QueryHandler(OrderQueriesGateway::HAS_ORDER_FOR)]
    public function hasOrderFor(#[Payload] HasOrderFor $query): bool
    {
        if ($query->processIds === [] || $query->inStatuses->isEmpty()) {
            return false;
        }

        return false !== $this->connection()->fetchOne(
            'SELECT 1 FROM ' . OrdersProjection::TABLE . '
              WHERE process_id IN (:processIds)
                AND status IN (:statuses)
                AND parties @> CAST(:parties AS JSONB)
              LIMIT 1',
            [
                'processIds' => $query->processIds,
                'statuses' => $query->inStatuses->values,
                'parties' => self::partyInRole($query->partyId, $query->role),
            ],
            ['processIds' => ArrayParameterType::STRING, 'statuses' => ArrayParameterType::STRING],
        );
    }

    #[QueryHandler(OrderQueriesGateway::HAS_ACTIVE_ORDER_FOR)]
    public function hasActiveOrderFor(#[Payload] HasActiveOrderFor $query): bool
    {
        if ($query->processIds === []) {
            return false;
        }

        return false !== $this->connection()->fetchOne(
            'SELECT 1 FROM ' . OrdersProjection::TABLE . '
              WHERE process_id IN (:processIds)
                AND status IN (:statuses)
                AND lines @> CAST(:lines AS JSONB)
              LIMIT 1',
            [
                'processIds' => $query->processIds,
                'statuses' => OrderStatuses::active()->values,
                'lines' => json_encode([['specification' => [$query->attribute => $query->value]]], \JSON_THROW_ON_ERROR),
            ],
            ['processIds' => ArrayParameterType::STRING, 'statuses' => ArrayParameterType::STRING],
        );
    }

    /** @return list<OrderLineSpecification> */
    #[QueryHandler(OrderQueriesGateway::LINE_SPECIFICATIONS_FOR_PARTY)]
    public function lineSpecificationsForParty(#[Payload] LineSpecificationsForParty $query): array
    {
        $specifications = $this->connection()->fetchFirstColumn(
            'SELECT line->\'specification\'
               FROM ' . OrdersProjection::TABLE . ' o, jsonb_array_elements(o.lines) AS line
              WHERE o.process_id = :processId
                AND o.parties @> CAST(:parties AS JSONB)
              ORDER BY o.order_id',
            ['processId' => $query->processId, 'parties' => self::partyInRole($query->partyId, $query->role)],
        );

        return array_map(
            static fn(string $specification): OrderLineSpecification => new OrderLineSpecification(json_decode($specification, true, flags: \JSON_THROW_ON_ERROR)),
            $specifications,
        );
    }

    private static function partyInRole(string $partyId, RoleInOrder $role): string
    {
        return json_encode([['partySnapshot' => ['partyId' => $partyId], 'roles' => [$role->name]]], \JSON_THROW_ON_ERROR);
    }

    private function connection(): Connection
    {
        $context = CachedConnectionFactory::createFor(new DbalReconnectableConnectionFactory($this->connectionFactory))->createContext();
        \assert($context instanceof DbalContext);

        return $context->getDbalConnection();
    }
}
