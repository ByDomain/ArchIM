<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\ReadModel;

use ByDomain\ArchIM\Product\ProductIdentifier;
use ByDomain\ArchIM\Quantity\Quantity;

/**
 * A component of an assembly at `level` (1 is a direct component of the product asked about): `quantity` in one
 * `assembly`, `totalQuantity` in one product asked about (the quantities along the path multiplied).
 */
final readonly class ComponentRecord
{
    public function __construct(
        public ProductIdentifier $component,
        public ProductIdentifier $assembly,
        public int $level,
        public Quantity $quantity,
        public Quantity $totalQuantity,
    ) {}
}
