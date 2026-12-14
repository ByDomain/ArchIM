<?php

declare(strict_types=1);

namespace ArchIM\CatalogSymfonyBundle\Ecotone;

use ArchIM\Catalog\Infrastructure\CatalogAssembly;
use Ecotone\Messaging\Attribute\ServiceContext;

/**
 * Catalog's own channels in the kernel (`CatalogAssembly::extensionObjects()`): `catalog.product_events`,
 * `catalog.product_attribution_events` and `catalog.party_events`, receiving Product's, Product attribution's and
 * Party's public events, and `catalog.housekeeping`.
 */
final class CatalogContext
{
    /** @return list<object> */
    #[ServiceContext]
    public function channels(): array
    {
        return new CatalogAssembly()->extensionObjects();
    }
}
