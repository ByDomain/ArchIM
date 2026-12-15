<?php

declare(strict_types=1);

namespace ArchIM\Ordering\Infrastructure\ReadModel;

use ArchIM\Ordering\PublishedLanguage\Issue;
use ArchIM\Ordering\PublishedLanguage\OrderId;
use ArchIM\Ordering\PublishedLanguage\OrderLine;
use ArchIM\Ordering\PublishedLanguage\OrderLineSpecification;
use ArchIM\Ordering\PublishedLanguage\OrderQueriesGateway;
use ArchIM\Ordering\PublishedLanguage\OrderStatus;
use ArchIM\Ordering\PublishedLanguage\OrderStatuses;
use ArchIM\Ordering\PublishedLanguage\OrderSummary;
use ArchIM\Ordering\PublishedLanguage\PartyInOrder;
use ArchIM\Ordering\PublishedLanguage\Query\FindOrders;
use ArchIM\Ordering\PublishedLanguage\Query\HasActiveOrderFor;
use ArchIM\Ordering\PublishedLanguage\Query\HasOrderFor;
use ArchIM\Ordering\PublishedLanguage\Query\LineSpecificationsForParty;
use ArchIM\Ordering\PublishedLanguage\RoleInOrder;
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
    private const string SUMMARY = 'SELECT order_id, process_id, status, issues, parties, lines FROM ' . OrdersProjection::TABLE;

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

    #[QueryHandler(OrderQueriesGateway::ORDER)]
    public function order(#[Payload] OrderId $orderId): ?OrderSummary
    {
        $row = $this->connection()->fetchAssociative(self::SUMMARY . ' WHERE order_id = :orderId', ['orderId' => (string) $orderId]);

        return $row === false ? null : self::summaryOf($row);
    }

    /** @return list<OrderSummary> */
    #[QueryHandler(OrderQueriesGateway::FIND)]
    public function find(#[Payload] FindOrders $query): array
    {
        $conditions = [];
        $parameters = [];
        if ($query->partyId !== null || $query->role !== null) {
            $party = ($query->partyId === null ? [] : ['partySnapshot' => ['partyId' => $query->partyId]])
                + ($query->role === null ? [] : ['roles' => [$query->role->name]]);
            $conditions[] = 'parties @> CAST(:parties AS JSONB)';
            $parameters['parties'] = json_encode([$party], \JSON_THROW_ON_ERROR);
        }
        if ($query->processId !== null) {
            $conditions[] = 'process_id = :processId';
            $parameters['processId'] = $query->processId;
        }
        if ($query->status !== null) {
            $conditions[] = 'status = :status';
            $parameters['status'] = $query->status->value;
        }
        $where = $conditions === [] ? '' : ' WHERE ' . implode(' AND ', $conditions);

        return array_map(self::summaryOf(...), $this->connection()->fetchAllAssociative(self::SUMMARY . $where . ' ORDER BY order_id', $parameters));
    }

    /** @param array<string, mixed> $row */
    private static function summaryOf(array $row): OrderSummary
    {
        /** @var list<array<string, mixed>> $issues */
        $issues = json_decode((string) $row['issues'], true, flags: \JSON_THROW_ON_ERROR);
        /** @var list<array<string, mixed>> $parties */
        $parties = json_decode((string) $row['parties'], true, flags: \JSON_THROW_ON_ERROR);
        /** @var list<array<string, mixed>> $lines */
        $lines = json_decode((string) $row['lines'], true, flags: \JSON_THROW_ON_ERROR);

        return new OrderSummary(
            OrderId::ofString((string) $row['order_id']),
            (string) $row['process_id'],
            OrderStatus::from((string) $row['status']),
            array_map(Issue::fromArray(...), $issues),
            array_map(PartyInOrder::fromArray(...), $parties),
            array_map(OrderLine::fromArray(...), $lines),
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
