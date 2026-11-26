<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\Infrastructure\ReadModel;

use ByDomain\ArchIM\Product\Infrastructure\Converter\StoredValues;
use ByDomain\ArchIM\Product\ProductIdentifier;
use ByDomain\ArchIM\Product\PublishedLanguage\ProductRelationshipId;
use ByDomain\ArchIM\Product\Relationship\ProductGraph;
use ByDomain\ArchIM\Product\Relationship\ProductRelationshipType;
use ByDomain\ArchIM\Validity;
use Doctrine\DBAL\Connection;
use Interop\Queue\ConnectionFactory;

/** `ProductGraph` over Product's read models, in the command's transaction. */
final readonly class DbalProductGraph implements ProductGraph
{
    private const string EDGES = ProductRelationshipsProjection::TABLE;

    /** The edge `e` overlaps the period from `:from` to `:to` (both inclusive, null is open). */
    private const string OVERLAPS = '(CAST(:validFrom AS timestamptz) IS NULL OR e.valid_to IS NULL OR e.valid_to >= CAST(:validFrom AS timestamptz))
        AND (CAST(:validTo AS timestamptz) IS NULL OR e.valid_from IS NULL OR e.valid_from <= CAST(:validTo AS timestamptz))';

    public function __construct(private ConnectionFactory $connectionFactory) {}

    public function isPublishedDuring(ProductIdentifier $product, Validity $validity): bool
    {
        return $this->connection()->fetchOne(
            'SELECT 1 FROM (
                SELECT min(valid_from) AS published_from, CASE WHEN bool_or(valid_to IS NULL) THEN NULL ELSE max(valid_to) END AS published_until
                  FROM ' . DefinitionVersionsProjection::TABLE . ' WHERE product_id = :product
            ) p
             WHERE p.published_from IS NOT NULL
               AND (CAST(:validTo AS timestamptz) IS NULL OR p.published_from <= CAST(:validTo AS timestamptz))
               AND (p.published_until IS NULL OR CAST(:validFrom AS timestamptz) IS NULL OR p.published_until > CAST(:validFrom AS timestamptz))',
            ['product' => (string) $product, ...StoredValues::validity($validity)],
        ) !== false;
    }

    public function leadsTo(ProductIdentifier $from, ProductIdentifier $to, ProductRelationshipType $type, Validity $validity): bool
    {
        return $this->connection()->fetchOne(
            'WITH RECURSIVE reached(id) AS (
                SELECT CAST(:start AS TEXT)
                UNION
                SELECT e.to_id FROM ' . self::EDGES . ' e JOIN reached r ON e.from_id = r.id
                 WHERE e.type = :type AND ' . self::OVERLAPS . '
            )
            SELECT 1 FROM reached WHERE id = :target',
            ['start' => (string) $from, 'target' => (string) $to, 'type' => $type->value, ...StoredValues::validity($validity)],
        ) !== false;
    }

    public function overlapping(ProductIdentifier $from, ProductIdentifier $to, ProductRelationshipType $type, Validity $validity): int
    {
        return (int) $this->connection()->fetchOne(
            'SELECT count(DISTINCT e.relationship_id) FROM ' . self::EDGES . ' e
              WHERE ((e.from_id = :from AND e.to_id = :to) OR (e.type IN (:symmetric) AND e.from_id = :to AND e.to_id = :from))
                AND e.type = :type AND ' . self::OVERLAPS,
            ['from' => (string) $from, 'to' => (string) $to, 'type' => $type->value, 'symmetric' => $type->isSymmetric() ? $type->value : '', ...StoredValues::validity($validity)],
        );
    }

    public function outgoing(ProductIdentifier $product, ProductRelationshipType $type, Validity $validity): int
    {
        return (int) $this->connection()->fetchOne(
            'SELECT count(*) FROM ' . self::EDGES . ' e WHERE e.from_id = :product AND e.type = :type AND ' . self::OVERLAPS,
            ['product' => (string) $product, 'type' => $type->value, ...StoredValues::validity($validity)],
        );
    }

    public function stillValidAt(ProductIdentifier $product, \DateTimeImmutable $at): array
    {
        return array_map(
            ProductRelationshipId::ofString(...),
            $this->connection()->fetchFirstColumn(
                'SELECT DISTINCT e.relationship_id FROM ' . self::EDGES . ' e
                  WHERE (e.from_id = :product OR e.to_id = :product)
                    AND (e.valid_to IS NULL OR e.valid_to >= :at) AND (e.valid_from IS NULL OR e.valid_from < :at)
                  ORDER BY e.relationship_id',
                ['product' => (string) $product, 'at' => StoredValues::date($at)],
            ),
        );
    }

    private function connection(): Connection
    {
        return ReadModelConnection::of($this->connectionFactory);
    }
}
