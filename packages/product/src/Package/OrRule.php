<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\Package;

use Assert\Assertion;

/**
 * OR composition: at least one rule must be satisfied.
 */
final class OrRule extends SelectionRule
{
    /** @param SelectionRule[] $rules */
    public function __construct(private readonly array $rules)
    {
        Assertion::notEmpty($rules, 'Rules must not be empty');
        Assertion::allIsInstanceOf($rules, SelectionRule::class, 'Rules must be a list of SelectionRules');
    }

    public function __toString(): string
    {
        return sprintf('OR(%d rules)', count($this->rules));
    }

    public function isSatisfiedBy(array $selection): bool
    {
        return array_any($this->rules, static fn($rule) => $rule->isSatisfiedBy($selection));
    }
}
