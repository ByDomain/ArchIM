<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\Package;

/**
 * SelectionRule defines constraints about how products can be selected in a package.
 */
abstract class SelectionRule implements \Stringable
{
    abstract public function __toString(): string;

    /** @param SelectedProduct[] $selection */
    abstract public function isSatisfiedBy(array $selection): bool;

    /**
     * The configuration this rule is created from by `SelectionRuleFactory`; product sets are referenced by name.
     *
     * @return array<string, mixed>
     */
    abstract public function toConfig(): array;

    public static function isSubsetOf(ProductSet $sourceSet, int $min, int $max): self
    {
        return new IsSubsetOf($sourceSet, $min, $max);
    }

    public static function single(ProductSet $sourceSet): self
    {
        return new IsSubsetOf($sourceSet, 1, 1);
    }

    public static function optional(ProductSet $sourceSet): self
    {
        return new IsSubsetOf($sourceSet, 0, 1);
    }

    public static function required(ProductSet $sourceSet): self
    {
        return new IsSubsetOf($sourceSet, 1, PHP_INT_MAX);
    }

    public static function and(self ...$rules): self
    {
        return new AndRule($rules);
    }

    public static function or(self ...$rules): self
    {
        return new OrRule($rules);
    }

    public static function ifThen(self $condition, self ...$thenRules): self
    {
        return new ConditionalRule($condition, $thenRules);
    }

    public static function not(self $rule): self
    {
        return new NotRule($rule);
    }
}
