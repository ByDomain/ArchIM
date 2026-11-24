<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Capability\OperatingScope;

use Assert\Assertion;

final readonly class QuantityScope implements OperatingScope
{
    public function __construct(
        public int $maxQuantity,
        public QuantityPeriod $period,
    ) {
        if ($period !== QuantityPeriod::UNLIMITED) {
            Assertion::greaterThan($maxQuantity, 0, 'Max quantity must be positive for bounded periods');
        }
    }

    public static function unlimited(): self
    {
        return new self(PHP_INT_MAX, QuantityPeriod::UNLIMITED);
    }

    public static function maxPerDay(int $max): self
    {
        return new self($max, QuantityPeriod::PER_DAY);
    }

    public static function maxPerWeek(int $max): self
    {
        return new self($max, QuantityPeriod::PER_WEEK);
    }

    public static function maxPerMonth(int $max): self
    {
        return new self($max, QuantityPeriod::PER_MONTH);
    }

    public static function maxPerYear(int $max): self
    {
        return new self($max, QuantityPeriod::PER_YEAR);
    }

    public function scopeType(): string
    {
        return 'QUANTITY';
    }

    public function satisfies(OperatingScope $requirement): bool
    {
        if (!$requirement instanceof self) {
            return false;
        }
        if ($this->period === QuantityPeriod::UNLIMITED) {
            return true;
        }
        if ($requirement->period === QuantityPeriod::UNLIMITED) {
            return true;
        }

        return $this->period === $requirement->period && $this->maxQuantity >= $requirement->maxQuantity;
    }

    public function equals(OperatingScope $other): bool
    {
        return $other instanceof self && $this->maxQuantity === $other->maxQuantity && $this->period === $other->period;
    }

    public function allows(int $quantity): bool
    {
        return $this->period === QuantityPeriod::UNLIMITED || $quantity <= $this->maxQuantity;
    }
}
