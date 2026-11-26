<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product;

/** What a definition defines; fixed when its first draft is defined. */
enum ProductKind: string
{
    case PRODUCT_TYPE = 'PRODUCT_TYPE';
    case PACKAGE_TYPE = 'PACKAGE_TYPE';

    public static function of(Product $definition): self
    {
        return match (true) {
            $definition instanceof ProductType => self::PRODUCT_TYPE,
            $definition instanceof PackageType => self::PACKAGE_TYPE,
            default => throw new \InvalidArgumentException('Unknown definition: ' . $definition::class),
        };
    }
}
