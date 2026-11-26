<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\Applicability;

final class AndConstraint extends ApplicabilityConstraint
{
    /** @param ApplicabilityConstraint[] $constraints */
    public function __construct(private readonly array $constraints) {}

    public function isSatisfiedBy(ApplicabilityContext $context): bool
    {
        return array_all($this->constraints, static fn($constraint) => $constraint->isSatisfiedBy($context));
    }

    public function toConfig(): array
    {
        return ['type' => 'and', 'constraints' => array_values(array_map(static fn(ApplicabilityConstraint $constraint): array => $constraint->toConfig(), $this->constraints))];
    }
}
