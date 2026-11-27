<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\ReadModel;

use ByDomain\ArchIM\Product\ProductIdentifier;
use Ecotone\Dbal\DbalTransaction\DbalTransaction;
use Ecotone\Messaging\Attribute\BusinessMethod;
use Ecotone\Messaging\Attribute\Parameter\Payload;

/**
 * The read side of Product's published definitions, the relationships between them and the parties behind them,
 * answered by `Infrastructure\ReadModel\DbalProductQueries` from the read models `DefinitionVersionsProjection`,
 * `ProductRelationshipsProjection` and `ProductPartyLinksProjection` keep in the command's transaction. Used by Product's own HTTP API; other modules
 * keep their own projections of Product's public events. Drafts are read from `ProductDefinitionGateway`.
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
    public const string PARTIES_OF_PRODUCT = 'product.read.parties-of-product';
    public const string PRODUCTS_OF_PARTY = 'product.read.products-of-party';
    public const string PARTIES_OF_COMPONENTS = 'product.read.parties-of-components';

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

    /**
     * Links stay when a definition is withdrawn (who manufactured a product remains a fact), so the result may hold a
     * withdrawn product; join it with `versionValidAt` for published ones only.
     *
     * @return list<ProductPartyLinkRecord> by role, then party
     */
    #[BusinessMethod(self::PARTIES_OF_PRODUCT)]
    public function partiesOf(#[Payload] FindPartiesOfProduct $query): array;

    /**
     * Includes the links of withdrawn definitions, as `partiesOf`.
     *
     * @return list<ProductPartyLinkRecord> by role, then product
     */
    #[BusinessMethod(self::PRODUCTS_OF_PARTY)]
    public function productsOf(#[Payload] FindProductsOfParty $query): array;

    /** @return list<ComponentPartyRecord> depth first, as `components` explodes the assembly */
    #[BusinessMethod(self::PARTIES_OF_COMPONENTS)]
    public function partiesOfComponents(#[Payload] FindPartiesOfComponents $query): array;
}
