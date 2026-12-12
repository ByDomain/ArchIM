<?php

declare(strict_types=1);

namespace ArchIM\Product\ReadModel;

use ArchIM\Product\ProductIdentifier;
use ArchIM\Product\PublishedLanguage\ProductRelationshipId;
use Ecotone\Dbal\DbalTransaction\DbalTransaction;
use Ecotone\Messaging\Attribute\BusinessMethod;
use Ecotone\Messaging\Attribute\Parameter\Payload;

/**
 * The read side of Product's published definitions and the relationships between them, answered by
 * `Infrastructure\ReadModel\DbalProductQueries` from the read models `DefinitionVersionsProjection` and
 * `ProductRelationshipsProjection` keep in the command's transaction. Used by Product's own HTTP API; other modules keep
 * their own projections of Product's public events. Drafts are read from `ProductDefinitionGateway`. The parties behind
 * a product are Product attribution's (ADR 0021).
 */
#[DbalTransaction]
interface ProductQueriesGateway
{
    public const string VERSION_VALID_AT = 'product.read.version-valid-at';
    public const string VERSIONS = 'product.read.versions';
    public const string DEFINITIONS_VALID_AT = 'product.read.definitions-valid-at';
    public const string COMPONENTS = 'product.read.components';
    public const string WHERE_USED = 'product.read.where-used';
    public const string RELATED_PRODUCTS = 'product.read.related-products';
    public const string RELATIONSHIP = 'product.read.relationship';

    #[BusinessMethod(self::VERSION_VALID_AT)]
    public function versionValidAt(#[Payload] FindVersionValidAt $query): ?PublishedVersionRecord;

    /** @return list<PublishedVersionRecord> every published version, oldest first */
    #[BusinessMethod(self::VERSIONS)]
    public function versions(#[Payload] ProductIdentifier $productId): array;

    /** @return list<DefinitionSummary> */
    #[BusinessMethod(self::DEFINITIONS_VALID_AT)]
    public function definitionsValidAt(#[Payload] FindDefinitionsValidAt $query): array;

    /** @return list<ComponentRecord> depth first, each assembly followed by its components */
    #[BusinessMethod(self::COMPONENTS)]
    public function components(#[Payload] FindComponents $query): array;

    /** @return list<WhereUsedRecord> */
    #[BusinessMethod(self::WHERE_USED)]
    public function whereUsed(#[Payload] FindWhereUsed $query): array;

    /** @return list<ProductRelationshipRecord> */
    #[BusinessMethod(self::RELATED_PRODUCTS)]
    public function relatedProducts(#[Payload] FindRelatedProducts $query): array;

    /** A relationship as it was added, from `from` to `to` (a symmetric one too), with its validity now; null when it was never added. */
    #[BusinessMethod(self::RELATIONSHIP)]
    public function relationship(#[Payload] ProductRelationshipId $relationshipId): ?ProductRelationshipRecord;
}
