<?php

declare(strict_types=1);

namespace ArchIM\Product\ProductTypeFactory;

use ArchIM\Product\Applicability\ApplicabilityConstraint;

final class ApplicabilityConstraintFactory
{
    /** @param array<string, mixed> $config */
    public function create(array $config): ApplicabilityConstraint
    {
        return match ($config['type']) {
            'alwaysTrue' => ApplicabilityConstraint::alwaysTrue(),
            'equals' => ApplicabilityConstraint::equalsTo($config['parameter'], $config['value']),
            'in' => ApplicabilityConstraint::in($config['parameter'], ...$config['values']),
            'greaterThan' => ApplicabilityConstraint::greaterThan($config['parameter'], self::decimal($config['threshold'])),
            'lessThan' => ApplicabilityConstraint::lessThan($config['parameter'], self::decimal($config['threshold'])),
            'between' => ApplicabilityConstraint::between($config['parameter'], self::decimal($config['min']), self::decimal($config['max'])),
            'not' => ApplicabilityConstraint::not($this->create($config['constraint'])),
            'and' => ApplicabilityConstraint::and(...array_map($this->create(...), $config['constraints'])),
            'or' => ApplicabilityConstraint::or(...array_map($this->create(...), $config['constraints'])),
            default => throw new \InvalidArgumentException(
                sprintf("Unknown applicability constraint type '%s'", $config['type']),
            ),
        };
    }

    /**
     * A number is a decimal string; a whole number is also read as one: definitions stored while the numbers were
     * integers, and configurations that write whole numbers as JSON numbers.
     */
    private static function decimal(int|string $number): string
    {
        return (string) $number;
    }
}
