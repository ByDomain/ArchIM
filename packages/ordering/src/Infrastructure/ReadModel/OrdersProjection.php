<?php

declare(strict_types=1);

namespace ArchIM\Ordering\Infrastructure\ReadModel;

use ArchIM\Ordering\Event\FulfillmentStateUpdated;
use ArchIM\Ordering\Event\OrderCancelled;
use ArchIM\Ordering\Event\OrderConfirmed;
use ArchIM\Ordering\Event\OrderLineAdded;
use ArchIM\Ordering\Event\OrderLineRemoved;
use ArchIM\Ordering\Event\OrderPlaced;
use ArchIM\Ordering\Order;
use ArchIM\Ordering\PublishedLanguage\Issue;
use ArchIM\Ordering\PublishedLanguage\OrderLine;
use ArchIM\Ordering\PublishedLanguage\OrderStatus;
use Doctrine\DBAL\Connection;
use Ecotone\Dbal\DbalReconnectableConnectionFactory;
use Ecotone\Enqueue\CachedConnectionFactory;
use Ecotone\EventSourcing\Attribute\FromAggregateStream;
use Ecotone\EventSourcing\Attribute\ProjectionDelete;
use Ecotone\EventSourcing\Attribute\ProjectionInitialization;
use Ecotone\EventSourcing\Attribute\ProjectionReset;
use Ecotone\Modelling\Attribute\EventHandler;
use Ecotone\Projecting\Attribute\ProjectionV2;
use Enqueue\Dbal\DbalContext;
use Interop\Queue\ConnectionFactory;

/**
 * The orders as the queries across orders need them (`DbalOrderQueries`): process, status with the issues reported,
 * order-level parties and current lines, as JSONB with GIN indexes. Built from the order stream; it can be rebuilt from it.
 */
#[ProjectionV2(self::NAME)]
#[FromAggregateStream(Order::class)]
final readonly class OrdersProjection
{
    public const string NAME = 'ordering_orders';
    public const string TABLE = 'ordering_orders';

    /** Use the very `DbalConnectionFactory` service Ecotone uses, so the projection writes in the command's transaction. */
    public function __construct(private ConnectionFactory $connectionFactory) {}

    #[ProjectionInitialization]
    public function initialize(): void
    {
        foreach (self::schemaSql() as $statement) {
            $this->connection()->executeStatement($statement);
        }
    }

    #[ProjectionReset]
    public function reset(): void
    {
        $this->connection()->executeStatement('DELETE FROM ' . self::TABLE);
    }

    #[ProjectionDelete]
    public function delete(): void
    {
        $this->connection()->executeStatement('DROP TABLE IF EXISTS ' . self::TABLE);
    }

    #[EventHandler]
    public function whenOrderPlaced(OrderPlaced $event): void
    {
        $this->connection()->insert(self::TABLE, [
            'order_id' => (string) $event->orderId,
            'process_id' => $event->processId,
            'status' => OrderStatus::DRAFT->value,
            'issues' => '[]',
            'parties' => json_encode($event->parties->toArray(), \JSON_THROW_ON_ERROR),
            'lines' => json_encode(array_map(static fn(OrderLine $line): array => $line->toArray(), $event->lines), \JSON_THROW_ON_ERROR),
        ]);
    }

    #[EventHandler]
    public function whenOrderLineAdded(OrderLineAdded $event): void
    {
        $this->connection()->executeStatement(
            'UPDATE ' . self::TABLE . ' SET lines = lines || CAST(:line AS JSONB) WHERE order_id = :orderId',
            ['line' => json_encode([$event->line->toArray()], \JSON_THROW_ON_ERROR), 'orderId' => (string) $event->orderId],
        );
    }

    #[EventHandler]
    public function whenOrderLineRemoved(OrderLineRemoved $event): void
    {
        $this->connection()->executeStatement(
            'UPDATE ' . self::TABLE . ' SET lines = COALESCE(
                (SELECT jsonb_agg(line) FROM jsonb_array_elements(lines) AS line WHERE line->>\'id\' <> :lineId), \'[]\'::jsonb)
              WHERE order_id = :orderId',
            ['lineId' => (string) $event->lineId, 'orderId' => (string) $event->orderId],
        );
    }

    #[EventHandler]
    public function whenOrderConfirmed(OrderConfirmed $event): void
    {
        $this->status((string) $event->orderId, OrderStatus::CONFIRMED);
    }

    #[EventHandler]
    public function whenOrderCancelled(OrderCancelled $event): void
    {
        $this->status((string) $event->orderId, OrderStatus::CANCELLED, []);
    }

    #[EventHandler]
    public function whenFulfillmentStateUpdated(FulfillmentStateUpdated $event): void
    {
        $this->status((string) $event->orderId, $event->status, $event->issues);
    }

    /**
     * The table and the indexes of the queries across orders; idempotent.
     *
     * @return list<string>
     */
    public static function schemaSql(): array
    {
        return [
            'CREATE TABLE IF NOT EXISTS ' . self::TABLE . ' (
                order_id UUID PRIMARY KEY,
                process_id TEXT NOT NULL,
                status TEXT NOT NULL,
                parties JSONB NOT NULL,
                lines JSONB NOT NULL
            )',
            // the issues the fulfiller reported, read with the order since its HTTP API
            'ALTER TABLE ' . self::TABLE . ' ADD COLUMN IF NOT EXISTS issues JSONB NOT NULL DEFAULT \'[]\'',
            'CREATE INDEX IF NOT EXISTS ' . self::TABLE . '_process_status ON ' . self::TABLE . ' (process_id, status)',
            'CREATE INDEX IF NOT EXISTS ' . self::TABLE . '_parties ON ' . self::TABLE . ' USING GIN (parties jsonb_path_ops)',
            'CREATE INDEX IF NOT EXISTS ' . self::TABLE . '_lines ON ' . self::TABLE . ' USING GIN (lines jsonb_path_ops)',
        ];
    }

    /** @param list<Issue>|null $issues null when the change leaves the issues as they are */
    private function status(string $orderId, OrderStatus $status, ?array $issues = null): void
    {
        $changes = ['status' => $status->value];
        if ($issues !== null) {
            $changes['issues'] = json_encode(array_map(static fn(Issue $issue): array => $issue->toArray(), $issues), \JSON_THROW_ON_ERROR);
        }
        $this->connection()->update(self::TABLE, $changes, ['order_id' => $orderId]);
    }

    private function connection(): Connection
    {
        $context = CachedConnectionFactory::createFor(new DbalReconnectableConnectionFactory($this->connectionFactory))->createContext();
        \assert($context instanceof DbalContext);

        return $context->getDbalConnection();
    }
}
