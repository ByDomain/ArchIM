<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\Applicability;

final class OrConstraint extends ApplicabilityConstraint
{
    /** @param ApplicabilityConstraint[] $constraints */
    public function __construct(private readonly array $constraints) {}

    public function isSatisfiedBy(ApplicabilityContext $context): bool
    {
        return array_any($this->constraints, static fn($constraint) => $constraint->isSatisfiedBy($context));
    }
}
