<?php

declare(strict_types=1);

namespace ArchIM\Product\Package;

use ArchIM\Product\ProductIdentifier;
use Assert\Assertion;

/**
 * Represents a product selected by customer with quantity.
 * Used for validating package configuration against package structure rules.
 */
final readonly class SelectedProduct
{
    public function __construct(
        private ProductIdentifier $productId,
        private int $quantity,
    ) {
        Assertion::true($quantity > 0, 'Quantity must be > 0');
    }

    public function productId(): ProductIdentifier
    {
        return $this->productId;
    }

    public function quantity(): int
    {
        return $this->quantity;
    }
}
