<?php

declare(strict_types=1);

namespace ArchIM\Product\ReadModel;

use ArchIM\Product\ProductIdentifier;
use ArchIM\Quantity\Quantity;

/** An assembly using `component` (`quantity` in one assembly) at `level` (1 uses the product asked about directly). */
final readonly class WhereUsedRecord
{
    public function __construct(
        public ProductIdentifier $assembly,
        public ProductIdentifier $component,
        public int $level,
        public Quantity $quantity,
    ) {}
}
