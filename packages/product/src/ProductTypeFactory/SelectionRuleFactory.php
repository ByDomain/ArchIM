<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\ProductTypeFactory;

use ByDomain\ArchIM\Product\Package\ProductSet;
use ByDomain\ArchIM\Product\Package\SelectionRule;

/** Creates a package's selection rule from its configuration (`SelectionRule::toConfig()`), resolving sets by name. */
final class SelectionRuleFactory
{
    /**
     * @param array<string, mixed>      $config
     * @param array<string, ProductSet> $productSets by name
     */
    public function create(array $config, array $productSets): SelectionRule
    {
        return match ($config['type']) {
            'isSubsetOf' => SelectionRule::isSubsetOf(
                $productSets[$config['set']] ?? throw new \InvalidArgumentException(\sprintf("Unknown product set '%s'", $config['set'])),
                (int) $config['min'],
                $config['max'] === null ? PHP_INT_MAX : (int) $config['max'],
            ),
            'and' => SelectionRule::and(...array_map(fn(array $rule): SelectionRule => $this->create($rule, $productSets), $config['rules'])),
            'or' => SelectionRule::or(...array_map(fn(array $rule): SelectionRule => $this->create($rule, $productSets), $config['rules'])),
            'not' => SelectionRule::not($this->create($config['rule'], $productSets)),
            'ifThen' => SelectionRule::ifThen(
                $this->create($config['condition'], $productSets),
                ...array_map(fn(array $rule): SelectionRule => $this->create($rule, $productSets), $config['then']),
            ),
            default => throw new \InvalidArgumentException(\sprintf("Unknown selection rule type '%s'", $config['type'])),
        };
    }
}
