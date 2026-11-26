<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\Infrastructure\ReadModel;

use ByDomain\ArchIM\Product\Infrastructure\Converter\DefinitionEventConverters;
use ByDomain\ArchIM\Product\Infrastructure\Converter\DefinitionShape;
use ByDomain\ArchIM\Product\ProductIdentifier;
use ByDomain\ArchIM\Product\ProductKind;
use ByDomain\ArchIM\Product\ReadModel\DefinitionSummary;
use ByDomain\ArchIM\Product\ReadModel\FindDefinitionsValidAt;
use ByDomain\ArchIM\Product\ReadModel\FindVersionValidAt;
use ByDomain\ArchIM\Product\ReadModel\ProductQueriesGateway;
use ByDomain\ArchIM\Product\ReadModel\PublishedVersionRecord;
use Doctrine\DBAL\Connection;
use Ecotone\Messaging\Attribute\Parameter\Payload;
use Ecotone\Messaging\Attribute\Parameter\Reference;
use Ecotone\Messaging\Scheduling\EcotoneClockInterface;
use Ecotone\Modelling\Attribute\QueryHandler;
use Interop\Queue\ConnectionFactory;

/**
 * Answers `ProductQueriesGateway` from the table of `DefinitionVersionsProjection`. A query without a moment asks about
 * now, as told by Ecotone's clock.
 */
final readonly class DbalProductQueries
{
    private const string TABLE = DefinitionVersionsProjection::TABLE;

    /** A version valid at `:at`: from `valid_from` (inclusive) until `valid_to` (exclusive). */
    private const string VALID_AT = 'valid_from <= :at AND (valid_to IS NULL OR valid_to > :at)';

    public function __construct(private ConnectionFactory $connectionFactory) {}

    #[QueryHandler(ProductQueriesGateway::VERSION_VALID_AT)]
    public function versionValidAt(#[Payload] FindVersionValidAt $query, #[Reference] EcotoneClockInterface $clock): ?PublishedVersionRecord
    {
        $row = $this->connection()->fetchAssociative(
            'SELECT * FROM ' . self::TABLE . ' WHERE product_id = :productId AND ' . self::VALID_AT,
            ['productId' => (string) $query->productId, 'at' => DefinitionEventConverters::date($query->at ?? $clock->now())],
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
        $parameters = ['at' => DefinitionEventConverters::date($query->at ?? $clock->now())];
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
