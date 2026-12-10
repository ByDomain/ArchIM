<?php

declare(strict_types=1);

namespace ArchIM\Party\Capability\OperatingScope;

use Assert\Assertion;

final readonly class ProductScope implements OperatingScope
{
    /** @var list<string> each once, in the order first given: a set */
    public array $products;

    /** @param array<string> $products */
    public function __construct(array $products)
    {
        Assertion::notEmpty($products, 'Products cannot be empty');
        Assertion::allString($products, 'Products must all be strings');
        $this->products = array_values(array_unique($products));
    }

    public static function of(string ...$products): self
    {
        return new self($products);
    }

    public function scopeType(): string
    {
        return 'PRODUCT';
    }

    public function satisfies(OperatingScope $requirement): bool
    {
        if (!$requirement instanceof self) {
            return false;
        }

        foreach ($requirement->products as $product) {
            if (!in_array($product, $this->products, true)) {
                return false;
            }
        }

        return true;
    }

    public function equals(OperatingScope $other): bool
    {
        return $other instanceof self && SetOf::same($this->products, $other->products);
    }

    public function covers(string $product): bool
    {
        return in_array($product, $this->products, true);
    }
}
