<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\Package;

/**
 * NOT composition: rule must NOT be satisfied.
 */
final class NotRule extends SelectionRule
{
    public function __construct(private readonly SelectionRule $rule) {}

    public function __toString(): string
    {
        return sprintf('NOT(%s)', $this->rule);
    }

    public function isSatisfiedBy(array $selection): bool
    {
        return !$this->rule->isSatisfiedBy($selection);
    }

    public function toConfig(): array
    {
        return ['type' => 'not', 'rule' => $this->rule->toConfig()];
    }
}
