<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\Applicability;

final class NotConstraint extends ApplicabilityConstraint
{
    public function __construct(private readonly ApplicabilityConstraint $constraint) {}

    public function isSatisfiedBy(ApplicabilityContext $context): bool
    {
        return !$this->constraint->isSatisfiedBy($context);
    }

    public function toConfig(): array
    {
        return ['type' => 'not', 'constraint' => $this->constraint->toConfig()];
    }
}
