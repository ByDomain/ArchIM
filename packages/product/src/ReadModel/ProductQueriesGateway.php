<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\ReadModel;

use ByDomain\ArchIM\Product\ProductIdentifier;
use Ecotone\Dbal\DbalTransaction\DbalTransaction;
use Ecotone\Messaging\Attribute\BusinessMethod;
use Ecotone\Messaging\Attribute\Parameter\Payload;

/**
 * The read side of Product's published definitions, answered by `Infrastructure\ReadModel\DbalProductQueries` from the
 * read model `DefinitionVersionsProjection` keeps in the command's transaction. Used by Product's own HTTP API; other
 * modules keep their own projections of Product's public events. Drafts are read from `ProductDefinitionGateway`.
 */
#[DbalTransaction]
interface ProductQueriesGateway
{
    public const string VERSION_VALID_AT = 'product.read.version-valid-at';
    public const string VERSIONS = 'product.read.versions';
    public const string DEFINITIONS_VALID_AT = 'product.read.definitions-valid-at';

    #[BusinessMethod(self::VERSION_VALID_AT)]
    public function versionValidAt(#[Payload] FindVersionValidAt $query): ?PublishedVersionRecord;

    /** @return list<PublishedVersionRecord> every published version, oldest first */
    #[BusinessMethod(self::VERSIONS)]
    public function versions(#[Payload] ProductIdentifier $productId): array;

    /** @return list<DefinitionSummary> */
    #[BusinessMethod(self::DEFINITIONS_VALID_AT)]
    public function definitionsValidAt(#[Payload] FindDefinitionsValidAt $query): array;
}
