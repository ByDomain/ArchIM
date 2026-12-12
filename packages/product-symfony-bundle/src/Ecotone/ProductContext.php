<?php

declare(strict_types=1);

namespace ArchIM\ProductSymfonyBundle\Ecotone;

use ArchIM\Product\Infrastructure\ProductAssembly;
use Ecotone\Messaging\Attribute\ServiceContext;

/** Product's own channels in the kernel (`ProductAssembly::extensionObjects()`): `product.housekeeping`. */
final class ProductContext
{
    /** @return list<object> */
    #[ServiceContext]
    public function channels(): array
    {
        return new ProductAssembly()->extensionObjects();
    }
}
