<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\Feature\Constraint;

use Assert\Assertion;
use ByDomain\ArchIM\Product\Feature\FeatureValueType;

/**
 * Restricts date values to a date range [from, to].
 */
final class DateRangeConstraint extends AbstractFeatureValueConstraint
{
    final public const string TYPE = 'DATE_RANGE';

    public function __construct(
        private readonly \DateTimeImmutable $from,
        private readonly \DateTimeImmutable $to,
    ) {
        Assertion::lessOrEqualThan($from, $to, 'from must be before or equal to to');
    }

    public static function between(string $from, string $to): self
    {
        return new self(new \DateTimeImmutable($from), new \DateTimeImmutable($to));
    }

    public function valueType(): FeatureValueType
    {
        return FeatureValueType::DATE;
    }

    public function type(): string
    {
        return self::TYPE;
    }

    public function isValid(mixed $value): bool
    {
        if (!$value instanceof \DateTimeImmutable) {
            return false;
        }

        return $value >= $this->from && $value <= $this->to;
    }

    public function desc(): string
    {
        return sprintf('date between %s and %s', $this->from->format('Y-m-d'), $this->to->format('Y-m-d'));
    }

    public function from(): \DateTimeImmutable
    {
        return $this->from;
    }

    public function to(): \DateTimeImmutable
    {
        return $this->to;
    }
}
