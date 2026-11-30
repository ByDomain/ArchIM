<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Catalog\Infrastructure\ReadModel;

use ByDomain\ArchIM\Catalog\Entry\EntriesOfProducts;
use ByDomain\ArchIM\Catalog\Infrastructure\Converter\StoredValues;
use ByDomain\ArchIM\Catalog\Infrastructure\Product\CatalogProducts;
use ByDomain\ArchIM\Catalog\PublishedLanguage\CatalogEntryId;
use ByDomain\ArchIM\Catalog\PublishedLanguage\ProductId;
use ByDomain\ArchIM\Catalog\ReadModel\CatalogEntryRecord;
use ByDomain\ArchIM\Catalog\ReadModel\CatalogQueriesGateway;
use ByDomain\ArchIM\Catalog\ReadModel\FindEntriesOfProduct;
use ByDomain\ArchIM\Catalog\ReadModel\FindOffer;
use ByDomain\ArchIM\Catalog\ReadModel\OfferRecord;
use ByDomain\ArchIM\Validity;
use Doctrine\DBAL\Connection;
use Ecotone\Modelling\Attribute\QueryHandler;
use Interop\Queue\ConnectionFactory;

/**
 * Catalog's queries over `catalog_entries` and Catalog's record of Product's definitions. An entry is offered at a
 * moment when it was published, the moment is within its validity (both ends inclusive) and before its withdrawal, and
 * its definition has a version valid then: the latest version valid from it at the latest, before the definition's
 * withdrawal (exclusive), as in Product.
 */
final readonly class DbalCatalogQueries implements EntriesOfProducts
{
    public function __construct(private ConnectionFactory $connectionFactory) {}

    /** @return list<OfferRecord> */
    #[QueryHandler(CatalogQueriesGateway::OFFER)]
    public function offer(FindOffer $query): array
    {
        $rows = $this->connection()->fetchAllAssociative(
            'SELECT e.entry_id, e.product_id, e.texts -> CAST(:locale AS text) AS text, e.metadata, v.version_number, v.name AS product_name
             FROM ' . CatalogEntriesProjection::TABLE . ' e
             JOIN ' . CatalogProducts::PRODUCTS . ' p ON p.product_id = e.product_id
             JOIN LATERAL (
                 SELECT version_number, name FROM ' . CatalogProducts::VERSIONS . ' v
                 WHERE v.product_id = e.product_id AND v.valid_from <= CAST(:at AS timestamptz)
                 ORDER BY v.valid_from DESC LIMIT 1
             ) v ON true
             WHERE e.published
               AND e.channels @> jsonb_build_array(CAST(:channel AS text))
               AND e.texts -> CAST(:locale AS text) IS NOT NULL
               AND (e.valid_from IS NULL OR e.valid_from <= CAST(:at AS timestamptz))
               AND (e.valid_to IS NULL OR CAST(:at AS timestamptz) <= e.valid_to)
               AND (e.withdrawn_from IS NULL OR CAST(:at AS timestamptz) < e.withdrawn_from)
               AND (p.withdrawn_from IS NULL OR CAST(:at AS timestamptz) < p.withdrawn_from)
             ORDER BY e.texts -> CAST(:locale AS text) ->> \'name\', e.entry_id',
            ['channel' => (string) $query->channel, 'locale' => (string) $query->locale, 'at' => StoredValues::date($query->at)],
        );

        return array_map(static function (array $row): OfferRecord {
            $text = json_decode($row['text'], true, flags: \JSON_THROW_ON_ERROR);

            return new OfferRecord(
                CatalogEntryId::ofString($row['entry_id']),
                ProductId::of($row['product_id']),
                $text['name'],
                $text['description'],
                json_decode($row['metadata'], true, flags: \JSON_THROW_ON_ERROR),
                (int) $row['version_number'],
                $row['product_name'],
            );
        }, $rows);
    }

    /** @return list<CatalogEntryRecord> */
    #[QueryHandler(CatalogQueriesGateway::ENTRIES_OF_PRODUCT)]
    public function entriesOf(FindEntriesOfProduct $query): array
    {
        $rows = $this->connection()->fetchAllAssociative(
            'SELECT entry_id, product_id, published, withdrawn, withdrawn_from, channels, valid_from, valid_to
             FROM ' . CatalogEntriesProjection::TABLE . ' WHERE product_id = :product ORDER BY entry_id',
            ['product' => (string) $query->product],
        );

        return array_map(static fn(array $row): CatalogEntryRecord => new CatalogEntryRecord(
            CatalogEntryId::ofString($row['entry_id']),
            ProductId::of($row['product_id']),
            $row['withdrawn'] ? 'withdrawn' : ($row['published'] ? 'published' : 'draft'),
            json_decode($row['channels'], true, flags: \JSON_THROW_ON_ERROR),
            Validity::between(ReadModelConnection::toDate($row['valid_from']), ReadModelConnection::toDate($row['valid_to'])),
            ReadModelConnection::toDate($row['withdrawn_from']),
        ), $rows);
    }

    public function notWithdrawn(ProductId $product): array
    {
        return array_map(
            CatalogEntryId::ofString(...),
            $this->connection()->fetchFirstColumn('SELECT entry_id FROM ' . CatalogEntriesProjection::TABLE . ' WHERE product_id = :product AND NOT withdrawn ORDER BY entry_id', ['product' => (string) $product]),
        );
    }

    private function connection(): Connection
    {
        return ReadModelConnection::of($this->connectionFactory);
    }
}
