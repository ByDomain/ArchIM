<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Catalog\Infrastructure\ReadModel;

use ByDomain\ArchIM\Catalog\Category\Categories;
use ByDomain\ArchIM\Catalog\Category\Category;
use ByDomain\ArchIM\Catalog\Category\CategoryId;
use ByDomain\ArchIM\Catalog\Category\CategoryRef;
use ByDomain\ArchIM\Catalog\Entry\Channel;
use ByDomain\ArchIM\Catalog\Entry\EntriesOfProducts;
use ByDomain\ArchIM\Catalog\Infrastructure\Converter\StoredValues;
use ByDomain\ArchIM\Catalog\Infrastructure\Product\CatalogProducts;
use ByDomain\ArchIM\Catalog\PublishedLanguage\CatalogEntryId;
use ByDomain\ArchIM\Catalog\PublishedLanguage\ProductId;
use ByDomain\ArchIM\Catalog\ReadModel\CatalogEntryRecord;
use ByDomain\ArchIM\Catalog\ReadModel\CatalogQueriesGateway;
use ByDomain\ArchIM\Catalog\ReadModel\CategoryRecord;
use ByDomain\ArchIM\Catalog\ReadModel\CategoryTreeRecord;
use ByDomain\ArchIM\Catalog\ReadModel\FindCategories;
use ByDomain\ArchIM\Catalog\ReadModel\FindEntriesOfProduct;
use ByDomain\ArchIM\Catalog\ReadModel\FindOffer;
use ByDomain\ArchIM\Catalog\ReadModel\OfferRecord;
use ByDomain\ArchIM\Catalog\ReadModel\SearchOffer;
use ByDomain\ArchIM\Validity;
use Doctrine\DBAL\Connection;
use Ecotone\Modelling\Attribute\QueryHandler;
use Interop\Queue\ConnectionFactory;

/**
 * Catalog's queries over `catalog_entries` and Catalog's record of Product's definitions. An entry is offered at a
 * moment when it was published, the moment is within its validity (both ends inclusive) and before its withdrawal, and
 * its definition has a version valid then: the latest version valid from it at the latest, before the definition's
 * withdrawal (exclusive), as in Product. The search narrows the offer: full text over the entry's name and description
 * in the locale and the definition's name (PostgreSQL `simple` configuration, the same for every language), a category
 * and the categories below it shown at the moment, features of the definition version valid then, entry metadata.
 */
final readonly class DbalCatalogQueries implements EntriesOfProducts, Categories
{
    /**
     * The categories of `:channel` shown at `:at`: each valid then, reached from a root through categories valid then;
     * `path` orders them roots first, then depth first.
     */
    private const string SHOWN_CATEGORIES = 'shown AS (
        SELECT c.category_id, c.parent_id, c.names, ARRAY[c.category_id] AS path FROM ' . CategoriesProjection::TABLE . ' c
        WHERE c.channel = :channel AND c.parent_id IS NULL
          AND (c.valid_from IS NULL OR c.valid_from <= CAST(:at AS timestamptz)) AND (c.valid_to IS NULL OR CAST(:at AS timestamptz) <= c.valid_to)
        UNION ALL
        SELECT c.category_id, c.parent_id, c.names, shown.path || c.category_id FROM ' . CategoriesProjection::TABLE . ' c
        JOIN shown ON c.parent_id = shown.category_id
        WHERE c.channel = :channel
          AND (c.valid_from IS NULL OR c.valid_from <= CAST(:at AS timestamptz)) AND (c.valid_to IS NULL OR CAST(:at AS timestamptz) <= c.valid_to)
    )';

    public function __construct(private ConnectionFactory $connectionFactory) {}

    /** @return list<OfferRecord> */
    #[QueryHandler(CatalogQueriesGateway::OFFER)]
    public function offer(FindOffer $query): array
    {
        return $this->search(SearchOffer::all($query));
    }

    /** @return list<OfferRecord> */
    #[QueryHandler(CatalogQueriesGateway::SEARCH)]
    public function search(SearchOffer $query): array
    {
        $parameters = ['channel' => (string) $query->channel, 'locale' => (string) $query->locale, 'at' => StoredValues::date($query->at)];
        $with = '';
        $criteria = [];
        if ($query->category !== null) {
            $with = 'WITH RECURSIVE ' . self::SHOWN_CATEGORIES . ', below AS (
                SELECT category_id FROM shown WHERE category_id = :category
                UNION ALL
                SELECT shown.category_id FROM shown JOIN below ON shown.parent_id = below.category_id
            ) ';
            $criteria[] = "EXISTS (SELECT 1 FROM jsonb_array_elements(e.categories) place
                WHERE place->>'channel' = :channel AND place->>'category' IN (SELECT category_id FROM below))";
            $parameters['category'] = (string) $query->category;
        }
        if ($query->text !== null && trim($query->text) !== '') {
            $criteria[] = "to_tsvector('simple', (e.texts -> CAST(:locale AS text) ->> 'name') || ' ' || (e.texts -> CAST(:locale AS text) ->> 'description') || ' ' || v.name)
                @@ websearch_to_tsquery('simple', :text)";
            $parameters['text'] = $query->text;
        }
        foreach ($query->features as $index => $feature) {
            $criteria[] = \sprintf("EXISTS (SELECT 1 FROM jsonb_array_elements(v.definition -> 'features') feature
                WHERE feature ->> 'name' = :feature%1\$d AND (CAST(:value%1\$d AS text) IS NULL
                    OR (feature -> 'constraint' ->> 'type' = 'ALLOWED_VALUES' AND feature -> 'constraint' -> 'allowedValues' @> jsonb_build_array(CAST(:value%1\$d AS text)))
                    OR (feature -> 'constraint' ->> 'type' IN ('NUMERIC_RANGE', 'DECIMAL_RANGE') AND CAST(:number%1\$d AS numeric) IS NOT NULL
                        AND CAST(feature -> 'constraint' ->> 'min' AS numeric) <= CAST(:number%1\$d AS numeric)
                        AND CAST(:number%1\$d AS numeric) <= CAST(feature -> 'constraint' ->> 'max' AS numeric))))", $index);
            $parameters['feature' . $index] = $feature->name;
            $parameters['value' . $index] = $feature->value;
            $parameters['number' . $index] = $feature->number();
        }
        if ($query->metadata !== []) {
            $criteria[] = 'e.metadata @> CAST(:metadata AS jsonb)';
            $parameters['metadata'] = json_encode((object) $query->metadata, \JSON_THROW_ON_ERROR);
        }

        $rows = $this->connection()->fetchAllAssociative(
            $with . 'SELECT e.entry_id, e.product_id, e.texts -> CAST(:locale AS text) AS text, e.metadata, v.version_number, v.name AS product_name
             FROM ' . CatalogEntriesProjection::TABLE . ' e
             JOIN ' . CatalogProducts::PRODUCTS . ' p ON p.product_id = e.product_id
             JOIN LATERAL (
                 SELECT version_number, name, definition FROM ' . CatalogProducts::VERSIONS . ' v
                 WHERE v.product_id = e.product_id AND v.valid_from <= CAST(:at AS timestamptz)
                 ORDER BY v.valid_from DESC LIMIT 1
             ) v ON true
             WHERE e.published
               AND e.channels @> jsonb_build_array(CAST(:channel AS text))
               AND e.texts -> CAST(:locale AS text) IS NOT NULL
               AND (e.valid_from IS NULL OR e.valid_from <= CAST(:at AS timestamptz))
               AND (e.valid_to IS NULL OR CAST(:at AS timestamptz) <= e.valid_to)
               AND (e.withdrawn_from IS NULL OR CAST(:at AS timestamptz) < e.withdrawn_from)
               AND (p.withdrawn_from IS NULL OR CAST(:at AS timestamptz) < p.withdrawn_from)'
            . implode('', array_map(static fn(string $criterion): string => ' AND ' . $criterion, $criteria)) . '
             ORDER BY e.texts -> CAST(:locale AS text) ->> \'name\', e.entry_id',
            $parameters,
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

    /** @return list<CategoryRecord> */
    #[QueryHandler(CatalogQueriesGateway::CATEGORIES)]
    public function categories(FindCategories $query): array
    {
        $rows = $this->connection()->fetchAllAssociative(
            'WITH RECURSIVE ' . self::SHOWN_CATEGORIES . '
             SELECT category_id, parent_id, names ->> CAST(:locale AS text) AS name FROM shown ORDER BY path',
            ['channel' => (string) $query->channel, 'locale' => (string) $query->locale, 'at' => StoredValues::date($query->at)],
        );

        return array_map(static fn(array $row): CategoryRecord => new CategoryRecord(
            CategoryId::of($row['category_id']),
            $row['parent_id'] === null ? null : CategoryId::of($row['parent_id']),
            $row['name'],
        ), $rows);
    }

    /** One statement, so that the categories and the version are of the same revision. */
    #[QueryHandler(CatalogQueriesGateway::CATEGORY_TREE)]
    public function categoryTree(Channel $channel): ?CategoryTreeRecord
    {
        $rows = $this->connection()->fetchAllAssociative(
            'SELECT t.version, c.category_id, c.parent_id, c.names, c.valid_from, c.valid_to
             FROM ' . CategoriesProjection::TREES . ' t
             LEFT JOIN ' . CategoriesProjection::TABLE . ' c ON c.channel = t.channel
             WHERE t.channel = :channel
             ORDER BY c.category_id',
            ['channel' => (string) $channel],
        );
        if ($rows === []) {
            return null;
        }

        return new CategoryTreeRecord(
            (int) $rows[0]['version'],
            array_values(array_map(
                static fn(array $row): Category => new Category(
                    CategoryId::of($row['category_id']),
                    $row['parent_id'] === null ? null : CategoryId::of($row['parent_id']),
                    json_decode($row['names'], true, flags: \JSON_THROW_ON_ERROR),
                    Validity::between(
                        $row['valid_from'] === null ? null : new \DateTimeImmutable($row['valid_from'])->setTimezone(new \DateTimeZone('UTC')),
                        $row['valid_to'] === null ? null : new \DateTimeImmutable($row['valid_to'])->setTimezone(new \DateTimeZone('UTC')),
                    ),
                ),
                array_filter($rows, static fn(array $row): bool => $row['category_id'] !== null),
            )),
        );
    }

    public function exists(CategoryRef $category): bool
    {
        return (bool) $this->connection()->fetchOne(
            'SELECT 1 FROM ' . CategoriesProjection::TABLE . ' WHERE channel = :channel AND category_id = :category',
            ['channel' => (string) $category->channel, 'category' => (string) $category->category],
        );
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
