<?php

declare(strict_types=1);

namespace ArchIM\ProductAttributionSymfonyBundle\Ecotone;

use ArchIM\ProductAttribution\Infrastructure\ProductAttributionAssembly;
use Ecotone\Messaging\Attribute\ServiceContext;

/**
 * Product attribution's own channels in the kernel (`ProductAttributionAssembly::extensionObjects()`):
 * `product_attribution.product_events` and `product_attribution.party_events`, receiving Product's and Party's public
 * events.
 */
final class ProductAttributionContext
{
    /** @return list<object> */
    #[ServiceContext]
    public function channels(): array
    {
        return new ProductAttributionAssembly()->extensionObjects();
    }
}
