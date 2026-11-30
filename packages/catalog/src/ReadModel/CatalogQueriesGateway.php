<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Catalog\ReadModel;

use Ecotone\Dbal\DbalTransaction\DbalTransaction;
use Ecotone\Messaging\Attribute\BusinessMethod;
use Ecotone\Messaging\Attribute\Parameter\Payload;

/**
 * The read side of Catalog, answered by `Infrastructure\ReadModel\DbalCatalogQueries` from the entries' read model and
 * Catalog's record of Product's definitions. Used by Catalog's own HTTP API; other modules keep their own projections
 * of Catalog's public events.
 */
#[DbalTransaction]
interface CatalogQueriesGateway
{
    public const string OFFER = 'catalog.read.offer';
    public const string ENTRIES_OF_PRODUCT = 'catalog.read.entries-of-product';

    /**
     * Published entries offered in the channel, with a text in the locale, valid at the moment, not withdrawn from it,
     * whose definition has a version valid then.
     *
     * @return list<OfferRecord> by name
     */
    #[BusinessMethod(self::OFFER)]
    public function offer(#[Payload] FindOffer $query): array;

    /** @return list<CatalogEntryRecord> */
    #[BusinessMethod(self::ENTRIES_OF_PRODUCT)]
    public function entriesOf(#[Payload] FindEntriesOfProduct $query): array;
}
