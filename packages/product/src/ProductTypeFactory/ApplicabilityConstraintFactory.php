<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\ProductTypeFactory;

use ByDomain\ArchIM\Product\Applicability\ApplicabilityConstraint;

final class ApplicabilityConstraintFactory
{
    /** @param array<string, mixed> $config */
    public function create(array $config): ApplicabilityConstraint
    {
        return match ($config['type']) {
            'alwaysTrue' => ApplicabilityConstraint::alwaysTrue(),
            'equals' => ApplicabilityConstraint::equalsTo($config['parameter'], $config['value']),
            'in' => ApplicabilityConstraint::in($config['parameter'], ...$config['values']),
            'greaterThan' => ApplicabilityConstraint::greaterThan($config['parameter'], $config['threshold']),
            'lessThan' => ApplicabilityConstraint::lessThan($config['parameter'], $config['threshold']),
            'between' => ApplicabilityConstraint::between($config['parameter'], $config['min'], $config['max']),
            'not' => ApplicabilityConstraint::not($this->create($config['constraint'])),
            'and' => ApplicabilityConstraint::and(...array_map($this->create(...), $config['constraints'])),
            'or' => ApplicabilityConstraint::or(...array_map($this->create(...), $config['constraints'])),
            default => throw new \InvalidArgumentException(
                sprintf("Unknown applicability constraint type '%s'", $config['type']),
            ),
        };
    }
}
