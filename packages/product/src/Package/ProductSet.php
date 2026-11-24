<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\Package;

use Assert\Assertion;
use ByDomain\ArchIM\Product\ProductIdentifier;

/**
 * ProductSet represents a named collection of products available for selection in a package.
 */
final readonly class ProductSet
{
    /** @var ProductIdentifier[] */
    private array $products;

    public function __construct(
        private string $name,
        array $products,
    ) {
        Assertion::notEmpty($name, 'ProductSet name must be defined');
        Assertion::notEmpty($products, 'ProductSet must not be empty');
        Assertion::allIsInstanceOf($products, ProductIdentifier::class, 'ProductSet must be a list of ProductIdentifiers');

        $this->products = array_values($products);
    }

    public function __toString(): string
    {
        return sprintf("ProductSet{name='%s', products=%s}", $this->name, json_encode(array_map('strval', $this->products), JSON_THROW_ON_ERROR));
    }

    public static function singleOf(string $name, ProductIdentifier $id): self
    {
        return new self($name, [$id]);
    }

    public static function of(string $name, ProductIdentifier ...$ids): self
    {
        return new self($name, $ids);
    }

    public function name(): string
    {
        return $this->name;
    }

    /** @return ProductIdentifier[] */
    public function products(): array
    {
        return $this->products;
    }

    public function contains(ProductIdentifier $productId): bool
    {
        return array_any($this->products, static fn($p) => (string) $p === (string) $productId);
    }
}
