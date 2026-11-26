<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\Package;

use Assert\Assertion;

/**
 * Basic selection rule: customer selection must contain between min and max products from sourceSet.
 */
final class IsSubsetOf extends SelectionRule
{
    public function __construct(
        private readonly ProductSet $sourceSet,
        private readonly int $min,
        private readonly int $max,
    ) {
        Assertion::true($min >= 0, 'Min must be >= 0');
        Assertion::true($max >= $min, 'Max must be >= min');
    }

    public function __toString(): string
    {
        return sprintf("IsSubsetOf{set='%s', min=%d, max=%d}", $this->sourceSet->name(), $this->min, $this->max);
    }

    public function isSatisfiedBy(array $selection): bool
    {
        $count = 0;
        foreach ($selection as $s) {
            if ($this->sourceSet->contains($s->productId())) {
                $count += $s->quantity();
            }
        }

        return $count >= $this->min && $count <= $this->max;
    }

    /** An unbounded maximum is null. */
    public function toConfig(): array
    {
        return ['type' => 'isSubsetOf', 'set' => $this->sourceSet->name(), 'min' => $this->min, 'max' => $this->max === PHP_INT_MAX ? null : $this->max];
    }
}
