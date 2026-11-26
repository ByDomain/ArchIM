<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\Infrastructure\ReadModel;

use ByDomain\ArchIM\Product\Event\ProductRelationshipAdded;
use ByDomain\ArchIM\Product\Event\ProductRelationshipInvalidated;
use ByDomain\ArchIM\Product\Infrastructure\Converter\StoredValues;
use ByDomain\ArchIM\Product\ProductIdentifier;
use ByDomain\ArchIM\Product\ProductRelationship;
use Doctrine\DBAL\Connection;
use Ecotone\EventSourcing\Attribute\FromAggregateStream;
use Ecotone\EventSourcing\Attribute\ProjectionDelete;
use Ecotone\EventSourcing\Attribute\ProjectionInitialization;
use Ecotone\EventSourcing\Attribute\ProjectionReset;
use Ecotone\Modelling\Attribute\EventHandler;
use Ecotone\Projecting\Attribute\ProjectionV2;
use Interop\Queue\ConnectionFactory;

/**
 * The graph of product relationships, from the `product_relationship` stream: one row per edge with its validity (both
 * ends inclusive, null is open). A symmetric relationship has a second, `reverse` row, so it is visible from both
 * products. An invalidated relationship keeps its rows with the shortened validity. Synchronous: kept in the command's
 * transaction, and read by the defining policies (`DbalProductGraph`) of the next command.
 */
#[ProjectionV2(self::NAME)]
#[FromAggregateStream(ProductRelationship::class)]
final readonly class ProductRelationshipsProjection
{
    public const string NAME = 'product_relationships';
    public const string TABLE = 'product_relationships';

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
    public function whenProductRelationshipAdded(ProductRelationshipAdded $event): void
    {
        $validity = StoredValues::validity($event->validity);
        $row = [
            'relationship_id' => (string) $event->relationshipId,
            'type' => $event->type->value,
            'quantity_amount' => $event->quantity?->amount,
            'quantity_unit_symbol' => $event->quantity?->unit->symbol,
            'quantity_unit_name' => $event->quantity?->unit->name,
            'valid_from' => $validity['validFrom'],
            'valid_to' => $validity['validTo'],
            'added_at' => StoredValues::date($event->addedAt),
        ];
        $this->connection()->insert(self::TABLE, ['direction' => 'forward', ...self::ends($event->from, $event->to), ...$row]);
        if ($event->type->isSymmetric()) {
            $this->connection()->insert(self::TABLE, ['direction' => 'reverse', ...self::ends($event->to, $event->from), ...$row]);
        }
    }

    #[EventHandler]
    public function whenProductRelationshipInvalidated(ProductRelationshipInvalidated $event): void
    {
        $this->connection()->update(self::TABLE, ['valid_to' => StoredValues::date($event->validTo)], ['relationship_id' => (string) $event->relationshipId]);
    }

    /**
     * The table and its indexes; idempotent. Also run by the module's migration: the defining policies read the table
     * before the first relationship is projected.
     *
     * @return list<string>
     */
    public static function schemaSql(): array
    {
        return [
            'CREATE TABLE IF NOT EXISTS ' . self::TABLE . ' (
                relationship_id UUID NOT NULL,
                direction TEXT NOT NULL,
                from_id TEXT NOT NULL,
                from_id_type TEXT NOT NULL,
                to_id TEXT NOT NULL,
                to_id_type TEXT NOT NULL,
                type TEXT NOT NULL,
                quantity_amount NUMERIC,
                quantity_unit_symbol TEXT,
                quantity_unit_name TEXT,
                valid_from TIMESTAMPTZ,
                valid_to TIMESTAMPTZ,
                added_at TIMESTAMPTZ NOT NULL,
                PRIMARY KEY (relationship_id, direction)
            )',
            'CREATE INDEX IF NOT EXISTS ' . self::TABLE . '_from ON ' . self::TABLE . ' (from_id, type)',
            'CREATE INDEX IF NOT EXISTS ' . self::TABLE . '_to ON ' . self::TABLE . ' (to_id, type)',
        ];
    }

    /** @return array{from_id: string, from_id_type: string, to_id: string, to_id_type: string} */
    private static function ends(ProductIdentifier $from, ProductIdentifier $to): array
    {
        return ['from_id' => (string) $from, 'from_id_type' => $from->type(), 'to_id' => (string) $to, 'to_id_type' => $to->type()];
    }

    private function connection(): Connection
    {
        return ReadModelConnection::of($this->connectionFactory);
    }
}
