<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\Infrastructure\ReadModel;

use ByDomain\ArchIM\Product\Event\DefinitionWithdrawn;
use ByDomain\ArchIM\Product\Event\VersionPublished;
use ByDomain\ArchIM\Product\Infrastructure\Converter\DefinitionEventConverters;
use ByDomain\ArchIM\Product\Infrastructure\Converter\DefinitionShape;
use ByDomain\ArchIM\Product\ProductDefinition;
use ByDomain\ArchIM\Product\ProductKind;
use Doctrine\DBAL\Connection;
use Ecotone\EventSourcing\Attribute\FromAggregateStream;
use Ecotone\EventSourcing\Attribute\ProjectionDelete;
use Ecotone\EventSourcing\Attribute\ProjectionInitialization;
use Ecotone\EventSourcing\Attribute\ProjectionReset;
use Ecotone\Modelling\Attribute\EventHandler;
use Ecotone\Projecting\Attribute\ProjectionV2;
use Interop\Queue\ConnectionFactory;

/**
 * Published versions of every definition with their validity, from the `product_definition` stream: a version is valid
 * from its `valid_from` until `valid_to` (exclusive), which is set by the next version or the withdrawal. Drafts are
 * not kept here. Synchronous: kept in the command's transaction.
 */
#[ProjectionV2(self::NAME)]
#[FromAggregateStream(ProductDefinition::class)]
final readonly class DefinitionVersionsProjection
{
    public const string NAME = 'product_definition_versions';
    public const string TABLE = 'product_definition_versions';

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
    public function whenVersionPublished(VersionPublished $event): void
    {
        $productId = (string) $event->productId;
        $this->closeOpenVersion($productId, $event->validFrom);
        $this->connection()->insert(self::TABLE, [
            'product_id' => $productId,
            'version_number' => $event->versionNumber,
            'kind' => ProductKind::of($event->definition)->value,
            'name' => (string) $event->definition->name(),
            'valid_from' => DefinitionEventConverters::date($event->validFrom),
            'valid_to' => null,
            'published_at' => DefinitionEventConverters::date($event->publishedAt),
            'definition' => json_encode(DefinitionShape::of($event->definition), \JSON_THROW_ON_ERROR),
        ]);
    }

    #[EventHandler]
    public function whenDefinitionWithdrawn(DefinitionWithdrawn $event): void
    {
        $this->closeOpenVersion((string) $event->productId, $event->withdrawnFrom);
    }

    /**
     * The table and its indexes; idempotent.
     *
     * @return list<string>
     */
    public static function schemaSql(): array
    {
        return [
            'CREATE TABLE IF NOT EXISTS ' . self::TABLE . ' (
                product_id TEXT NOT NULL,
                version_number INTEGER NOT NULL,
                kind TEXT NOT NULL,
                name TEXT NOT NULL,
                valid_from TIMESTAMPTZ NOT NULL,
                valid_to TIMESTAMPTZ,
                published_at TIMESTAMPTZ NOT NULL,
                definition JSONB NOT NULL,
                PRIMARY KEY (product_id, version_number)
            )',
            'CREATE INDEX IF NOT EXISTS ' . self::TABLE . '_validity ON ' . self::TABLE . ' (valid_from, valid_to)',
            'CREATE INDEX IF NOT EXISTS ' . self::TABLE . '_name ON ' . self::TABLE . ' (lower(name) text_pattern_ops)',
        ];
    }

    private function closeOpenVersion(string $productId, \DateTimeImmutable $at): void
    {
        $this->connection()->executeStatement(
            'UPDATE ' . self::TABLE . ' SET valid_to = ? WHERE product_id = ? AND valid_to IS NULL',
            [DefinitionEventConverters::date($at), $productId],
        );
    }

    private function connection(): Connection
    {
        return ReadModelConnection::of($this->connectionFactory);
    }
}
