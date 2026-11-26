<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\Package;

use Assert\Assertion;

/**
 * Conditional rule: if condition is satisfied, then all thenRules must be satisfied.
 */
final class ConditionalRule extends SelectionRule
{
    /** @param SelectionRule[] $thenRules */
    public function __construct(
        private readonly SelectionRule $condition,
        private readonly array $thenRules,
    ) {
        Assertion::notEmpty($thenRules, 'Then rules must not be empty');
    }

    public function __toString(): string
    {
        return sprintf('IF(%s) THEN(%d rules)', $this->condition, count($this->thenRules));
    }

    public function isSatisfiedBy(array $selection): bool
    {
        if ($this->condition->isSatisfiedBy($selection)) {
            return SelectionRule::and(...$this->thenRules)->isSatisfiedBy($selection);
        }

        return true;
    }

    public function toConfig(): array
    {
        return [
            'type' => 'ifThen',
            'condition' => $this->condition->toConfig(),
            'then' => array_values(array_map(static fn(SelectionRule $rule): array => $rule->toConfig(), $this->thenRules)),
        ];
    }
}
