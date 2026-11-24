<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Quantity\Money;

final class Percentage
{
    private string $value; // BCMath string, 5 decimal places

    private function __construct(string $value)
    {
        if (bccomp($value, '0', 5) < 0) {
            throw new \InvalidArgumentException("Percentage can't be negative");
        }
        $this->value = $value;
    }

    public function __toString(): string
    {
        $stripped = rtrim(rtrim($this->value, '0'), '.');

        return $stripped . '%';
    }

    public static function of(float|int|string $percentage): self
    {
        return new self(bcadd((string) $percentage, '0', 5));
    }

    public static function ofFraction(float $v): self
    {
        return self::of(bcmul((string) $v, '100', 5));
    }

    public static function oneHundred(): self
    {
        return self::of(100);
    }

    public static function zero(): self
    {
        return self::of(0);
    }

    public function value(): string
    {
        return $this->value;
    }

    public function add(self $other): self
    {
        return new self(bcadd($this->value, $other->value, 5));
    }

    public function subtract(self $other): self
    {
        return new self(bcsub($this->value, $other->value, 5));
    }

    public function multiply(self $other): self
    {
        $result = bcdiv(bcmul($this->value, $other->value, 10), '100', 5);

        return new self($result);
    }
}
