<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\Infrastructure\ReadModel;

use ByDomain\ArchIM\Product\Infrastructure\Converter\DefinitionShape;
use ByDomain\ArchIM\Product\Infrastructure\Converter\StoredValues;
use ByDomain\ArchIM\Product\PartyLink\ProductPartyRole;
use ByDomain\ArchIM\Product\ProductIdentifier;
use ByDomain\ArchIM\Product\ProductKind;
use ByDomain\ArchIM\Product\PublishedLanguage\PartyId;
use ByDomain\ArchIM\Product\PublishedLanguage\ProductPartyLinkId;
use ByDomain\ArchIM\Product\PublishedLanguage\ProductRelationshipId;
use ByDomain\ArchIM\Product\ReadModel\ComponentPartyRecord;
use ByDomain\ArchIM\Product\ReadModel\ComponentRecord;
use ByDomain\ArchIM\Product\ReadModel\DefinitionSummary;
use ByDomain\ArchIM\Product\ReadModel\FindComponents;
use ByDomain\ArchIM\Product\ReadModel\FindDefinitionsValidAt;
use ByDomain\ArchIM\Product\ReadModel\FindPartiesOfComponents;
use ByDomain\ArchIM\Product\ReadModel\FindPartiesOfProduct;
use ByDomain\ArchIM\Product\ReadModel\FindProductsOfParty;
use ByDomain\ArchIM\Product\ReadModel\FindRelatedProducts;
use ByDomain\ArchIM\Product\ReadModel\FindVersionValidAt;
use ByDomain\ArchIM\Product\ReadModel\FindWhereUsed;
use ByDomain\ArchIM\Product\ReadModel\ProductPartyLinkRecord;
use ByDomain\ArchIM\Product\ReadModel\ProductQueriesGateway;
use ByDomain\ArchIM\Product\ReadModel\ProductRelationshipRecord;
use ByDomain\ArchIM\Product\ReadModel\PublishedVersionRecord;
use ByDomain\ArchIM\Product\ReadModel\WhereUsedRecord;
use ByDomain\ArchIM\Product\Relationship\ProductRelationshipType;
use ByDomain\ArchIM\Quantity\Quantity;
use ByDomain\ArchIM\Quantity\Unit;
use Doctrine\DBAL\Connection;
use Ecotone\Messaging\Attribute\Parameter\Payload;
use Ecotone\Messaging\Attribute\Parameter\Reference;
use Ecotone\Messaging\Scheduling\EcotoneClockInterface;
use Ecotone\Modelling\Attribute\QueryHandler;
use Interop\Queue\ConnectionFactory;

/**
 * Answers `ProductQueriesGateway` from the tables of `DefinitionVersionsProjection`, `ProductRelationshipsProjection` and
 * `ProductPartyLinksProjection`. A query without a moment asks about now, as told by Ecotone's clock.
 */
final readonly class DbalProductQueries
{
    private const string TABLE = DefinitionVersionsProjection::TABLE;
    private const string EDGES = ProductRelationshipsProjection::TABLE;
    private const string LINKS = ProductPartyLinksProjection::TABLE;

    /** Levels followed by an exploded composition or a transitive where-used; far beyond any real structure. */
    private const int MAX_DEPTH = 100;

    /** The relationship `e` is valid at `:at` (both ends inclusive, null is open). */
    private const string EDGE_VALID_AT = '(e.valid_from IS NULL OR e.valid_from <= :at) AND (e.valid_to IS NULL OR e.valid_to >= :at)';

    /**
     * The composition of `:product` valid at `:at` as the CTE `bom`, depth first down to `:maxLevel` (`:type` is
     * `CONSISTS_OF`): each component with its assembly, level, quantity in one assembly, total quantity and path.
     */
    private const string COMPOSITION = 'WITH RECURSIVE bom AS (
                SELECT e.to_id, e.to_id_type, e.from_id, e.from_id_type, 1 AS level, e.quantity_amount, e.quantity_unit_symbol,
                       e.quantity_unit_name, e.quantity_amount AS total, ARRAY[e.from_id, e.to_id] AS path
                  FROM ' . self::EDGES . ' e
                 WHERE e.from_id = :product AND e.type = :type AND ' . self::EDGE_VALID_AT . '
                UNION ALL
                SELECT e.to_id, e.to_id_type, e.from_id, e.from_id_type, b.level + 1, e.quantity_amount, e.quantity_unit_symbol,
                       e.quantity_unit_name, b.total * e.quantity_amount, b.path || e.to_id
                  FROM ' . self::EDGES . ' e JOIN bom b ON e.from_id = b.to_id
                 WHERE e.type = :type AND ' . self::EDGE_VALID_AT . ' AND b.level < :maxLevel AND NOT e.to_id = ANY(b.path)
            )';

    /** The link `l` is valid at `:at` (both ends inclusive, null is open). */
    private const string LINK_VALID_AT = '(l.valid_from IS NULL OR l.valid_from <= :at) AND (l.valid_to IS NULL OR l.valid_to >= :at)';

    /** A version valid at `:at`: from `valid_from` (inclusive) until `valid_to` (exclusive). */
    private const string VALID_AT = 'valid_from <= :at AND (valid_to IS NULL OR valid_to > :at)';

    public function __construct(private ConnectionFactory $connectionFactory) {}

    #[QueryHandler(ProductQueriesGateway::VERSION_VALID_AT)]
    public function versionValidAt(#[Payload] FindVersionValidAt $query, #[Reference] EcotoneClockInterface $clock): ?PublishedVersionRecord
    {
        $row = $this->connection()->fetchAssociative(
            'SELECT * FROM ' . self::TABLE . ' WHERE product_id = :productId AND ' . self::VALID_AT,
            ['productId' => (string) $query->productId, 'at' => StoredValues::date($query->at ?? $clock->now())],
        );

        return $row === false ? null : self::version($row);
    }

    /** @return list<PublishedVersionRecord> */
    #[QueryHandler(ProductQueriesGateway::VERSIONS)]
    public function versions(#[Payload] ProductIdentifier $productId): array
    {
        return array_map(
            self::version(...),
            $this->connection()->fetchAllAssociative('SELECT * FROM ' . self::TABLE . ' WHERE product_id = ? ORDER BY version_number', [(string) $productId]),
        );
    }

    /** @return list<DefinitionSummary> */
    #[QueryHandler(ProductQueriesGateway::DEFINITIONS_VALID_AT)]
    public function definitionsValidAt(#[Payload] FindDefinitionsValidAt $query, #[Reference] EcotoneClockInterface $clock): array
    {
        $conditions = [self::VALID_AT];
        $parameters = ['at' => StoredValues::date($query->at ?? $clock->now())];
        if ($query->kind !== null) {
            $conditions[] = 'kind = :kind';
            $parameters['kind'] = $query->kind->value;
        }
        if ($query->name !== null && trim($query->name) !== '') {
            $conditions[] = 'lower(name) LIKE :name ESCAPE \'!\'';
            $parameters['name'] = '%' . preg_replace('/[!%_]/', '!$0', mb_strtolower(trim($query->name))) . '%';
        }

        $rows = $this->connection()->fetchAllAssociative(
            'SELECT product_id, kind, name, version_number, valid_from, valid_to, definition->\'id\' AS id FROM ' . self::TABLE . '
              WHERE ' . implode(' AND ', $conditions) . ' ORDER BY lower(name), product_id LIMIT ' . $query->limit,
            $parameters,
        );

        return array_map(
            static fn(array $row): DefinitionSummary => new DefinitionSummary(
                DefinitionShape::toIdentifier(json_decode($row['id'], true, flags: \JSON_THROW_ON_ERROR)),
                ProductKind::from($row['kind']),
                $row['name'],
                (int) $row['version_number'],
                new \DateTimeImmutable($row['valid_from']),
                ReadModelConnection::toDate($row['valid_to']),
            ),
            $rows,
        );
    }

    /** @return list<ComponentRecord> */
    #[QueryHandler(ProductQueriesGateway::COMPONENTS)]
    public function components(#[Payload] FindComponents $query, #[Reference] EcotoneClockInterface $clock): array
    {
        $rows = $this->connection()->fetchAllAssociative(
            self::COMPOSITION . ' SELECT * FROM bom ORDER BY path',
            ['product' => (string) $query->productId, 'type' => ProductRelationshipType::CONSISTS_OF->value, 'at' => StoredValues::date($query->at ?? $clock->now()), 'maxLevel' => $query->exploded ? self::MAX_DEPTH : 1],
        );

        return array_map(static fn(array $row): ComponentRecord => new ComponentRecord(
            DefinitionShape::toIdentifier(['type' => $row['to_id_type'], 'value' => $row['to_id']]),
            DefinitionShape::toIdentifier(['type' => $row['from_id_type'], 'value' => $row['from_id']]),
            (int) $row['level'],
            self::quantity($row['quantity_amount'], $row),
            self::quantity($row['total'], $row),
        ), $rows);
    }

    /** @return list<WhereUsedRecord> */
    #[QueryHandler(ProductQueriesGateway::WHERE_USED)]
    public function whereUsed(#[Payload] FindWhereUsed $query, #[Reference] EcotoneClockInterface $clock): array
    {
        $rows = $this->connection()->fetchAllAssociative(
            'WITH RECURSIVE used AS (
                SELECT e.from_id, e.from_id_type, e.to_id, e.to_id_type, 1 AS level, e.quantity_amount, e.quantity_unit_symbol,
                       e.quantity_unit_name, ARRAY[e.to_id, e.from_id] AS path
                  FROM ' . self::EDGES . ' e
                 WHERE e.to_id = :product AND e.type = :type AND ' . self::EDGE_VALID_AT . '
                UNION ALL
                SELECT e.from_id, e.from_id_type, e.to_id, e.to_id_type, u.level + 1, e.quantity_amount, e.quantity_unit_symbol,
                       e.quantity_unit_name, u.path || e.from_id
                  FROM ' . self::EDGES . ' e JOIN used u ON e.to_id = u.from_id
                 WHERE e.type = :type AND ' . self::EDGE_VALID_AT . ' AND u.level < :maxLevel AND NOT e.from_id = ANY(u.path)
            )
            SELECT * FROM used ORDER BY level, from_id',
            ['product' => (string) $query->productId, 'type' => ProductRelationshipType::CONSISTS_OF->value, 'at' => StoredValues::date($query->at ?? $clock->now()), 'maxLevel' => $query->transitive ? self::MAX_DEPTH : 1],
        );

        return array_map(static fn(array $row): WhereUsedRecord => new WhereUsedRecord(
            DefinitionShape::toIdentifier(['type' => $row['from_id_type'], 'value' => $row['from_id']]),
            DefinitionShape::toIdentifier(['type' => $row['to_id_type'], 'value' => $row['to_id']]),
            (int) $row['level'],
            self::quantity($row['quantity_amount'], $row),
        ), $rows);
    }

    /** @return list<ProductRelationshipRecord> */
    #[QueryHandler(ProductQueriesGateway::RELATED_PRODUCTS)]
    public function relatedProducts(#[Payload] FindRelatedProducts $query, #[Reference] EcotoneClockInterface $clock): array
    {
        $type = $query->type === null ? '' : ' AND e.type = :type';
        $rows = $this->connection()->fetchAllAssociative(
            'SELECT * FROM ' . self::EDGES . ' e WHERE e.from_id = :product' . $type . ' AND ' . self::EDGE_VALID_AT . ' ORDER BY e.type, e.to_id',
            ['product' => (string) $query->productId, 'at' => StoredValues::date($query->at ?? $clock->now()), ...($query->type === null ? [] : ['type' => $query->type->value])],
        );

        return array_map(static fn(array $row): ProductRelationshipRecord => new ProductRelationshipRecord(
            ProductRelationshipId::ofString($row['relationship_id']),
            DefinitionShape::toIdentifier(['type' => $row['from_id_type'], 'value' => $row['from_id']]),
            ProductRelationshipType::from($row['type']),
            DefinitionShape::toIdentifier(['type' => $row['to_id_type'], 'value' => $row['to_id']]),
            $row['quantity_amount'] === null ? null : self::quantity($row['quantity_amount'], $row),
            ReadModelConnection::toDate($row['valid_from']),
            ReadModelConnection::toDate($row['valid_to']),
        ), $rows);
    }

    /** @return list<ProductPartyLinkRecord> */
    #[QueryHandler(ProductQueriesGateway::PARTIES_OF_PRODUCT)]
    public function partiesOf(#[Payload] FindPartiesOfProduct $query, #[Reference] EcotoneClockInterface $clock): array
    {
        return $this->links('l.product_id = :subject', (string) $query->productId, $query->role, $query->at ?? $clock->now(), 'l.role, l.party_id');
    }

    /** @return list<ProductPartyLinkRecord> */
    #[QueryHandler(ProductQueriesGateway::PRODUCTS_OF_PARTY)]
    public function productsOf(#[Payload] FindProductsOfParty $query, #[Reference] EcotoneClockInterface $clock): array
    {
        return $this->links('l.party_id = CAST(:subject AS uuid)', (string) $query->party, $query->role, $query->at ?? $clock->now(), 'l.role, l.product_id');
    }

    /** @return list<ComponentPartyRecord> */
    #[QueryHandler(ProductQueriesGateway::PARTIES_OF_COMPONENTS)]
    public function partiesOfComponents(#[Payload] FindPartiesOfComponents $query, #[Reference] EcotoneClockInterface $clock): array
    {
        $role = $query->role === null ? '' : ' AND l.role = :role';
        $rows = $this->connection()->fetchAllAssociative(
            self::COMPOSITION . '
            SELECT b.to_id, b.to_id_type, b.from_id, b.from_id_type, b.level, l.role, l.party_id
              FROM bom b JOIN ' . self::LINKS . ' l ON l.product_id = b.to_id
             WHERE ' . self::LINK_VALID_AT . $role . '
             ORDER BY b.path, l.role, l.party_id',
            [
                'product' => (string) $query->productId,
                'type' => ProductRelationshipType::CONSISTS_OF->value,
                'at' => StoredValues::date($query->at ?? $clock->now()),
                'maxLevel' => self::MAX_DEPTH,
                ...($query->role === null ? [] : ['role' => $query->role->name]),
            ],
        );

        return array_map(static fn(array $row): ComponentPartyRecord => new ComponentPartyRecord(
            DefinitionShape::toIdentifier(['type' => $row['to_id_type'], 'value' => $row['to_id']]),
            DefinitionShape::toIdentifier(['type' => $row['from_id_type'], 'value' => $row['from_id']]),
            (int) $row['level'],
            ProductPartyRole::of($row['role']),
            PartyId::ofString($row['party_id']),
        ), $rows);
    }

    /** @return list<ProductPartyLinkRecord> */
    private function links(string $subjectCondition, string $subject, ?ProductPartyRole $role, \DateTimeImmutable $at, string $orderBy): array
    {
        $rows = $this->connection()->fetchAllAssociative(
            'SELECT * FROM ' . self::LINKS . ' l WHERE ' . $subjectCondition . ($role === null ? '' : ' AND l.role = :role') . ' AND ' . self::LINK_VALID_AT . ' ORDER BY ' . $orderBy,
            ['subject' => $subject, 'at' => StoredValues::date($at), ...($role === null ? [] : ['role' => $role->name])],
        );

        return array_map(static fn(array $row): ProductPartyLinkRecord => new ProductPartyLinkRecord(
            ProductPartyLinkId::ofString($row['link_id']),
            DefinitionShape::toIdentifier(['type' => $row['product_id_type'], 'value' => $row['product_id']]),
            ProductPartyRole::of($row['role']),
            PartyId::ofString($row['party_id']),
            ReadModelConnection::toDate($row['valid_from']),
            ReadModelConnection::toDate($row['valid_to']),
        ), $rows);
    }

    /** @param array<string, mixed> $row */
    private static function quantity(string $amount, array $row): Quantity
    {
        return Quantity::of($amount, Unit::of($row['quantity_unit_symbol'], $row['quantity_unit_name']));
    }

    /** @param array<string, mixed> $row */
    private static function version(array $row): PublishedVersionRecord
    {
        return new PublishedVersionRecord(
            DefinitionShape::toDefinition(json_decode($row['definition'], true, flags: \JSON_THROW_ON_ERROR)),
            ProductKind::from($row['kind']),
            (int) $row['version_number'],
            new \DateTimeImmutable($row['valid_from']),
            ReadModelConnection::toDate($row['valid_to']),
            new \DateTimeImmutable($row['published_at']),
        );
    }

    private function connection(): Connection
    {
        return ReadModelConnection::of($this->connectionFactory);
    }
}
