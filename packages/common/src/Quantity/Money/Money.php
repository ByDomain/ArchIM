<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Quantity\Money;

use Assert\Assertion;

final class Money
{
    private const int SCALE = 10;

    private function __construct(
        private readonly string $amount,
        private readonly string $currencyCode,
    ) {}

    public function __toString(): string
    {
        return $this->currencyCode . ' ' . $this->value();
    }

    public function toArray(): array
    {
        return [
            'amount' => $this->amount,
            'currencyCode' => $this->currencyCode,
        ];
    }

    /** @param array{amount: string, currencyCode: string} $money */
    public static function fromArray(array $money): self
    {
        return self::of($money['amount'], $money['currencyCode']);
    }

    public static function of(float|int|string $amount, string $currencyCode): self
    {
        return new self(bcadd((string) $amount, '0', self::SCALE), strtoupper($currencyCode));
    }

    public static function zero(string $currencyCode): self
    {
        return self::of(0, $currencyCode);
    }

    public static function min(self $one, self $two): self
    {
        return $one->compareTo($two) <= 0 ? $one : $two;
    }

    public static function max(self $one, self $two): self
    {
        return $one->compareTo($two) <= 0 ? $two : $one;
    }

    public function add(self $toAdd): self
    {
        $this->assertSameCurrency($toAdd);

        return new self(bcadd($this->amount, $toAdd->amount, self::SCALE), $this->currencyCode);
    }

    public function subtract(self $toSubtract): self
    {
        $this->assertSameCurrency($toSubtract);

        return new self(bcsub($this->amount, $toSubtract->amount, self::SCALE), $this->currencyCode);
    }

    public function negate(): self
    {
        return new self(bcmul($this->amount, '-1', self::SCALE), $this->currencyCode);
    }

    public function abs(): self
    {
        if (bccomp($this->amount, '0', self::SCALE) < 0) {
            return $this->negate();
        }

        return $this;
    }

    public function multiply(float|int|Percentage|string $multiplier): self
    {
        if ($multiplier instanceof Percentage) {
            $factor = bcdiv($multiplier->value(), '100', 30);

            return new self(bcmul($this->amount, $factor, self::SCALE), $this->currencyCode);
        }

        return new self(bcmul($this->amount, (string) $multiplier, self::SCALE), $this->currencyCode);
    }

    public function divide(float|int|string $divisor): self
    {
        return new self(bcdiv($this->amount, (string) $divisor, self::SCALE), $this->currencyCode);
    }

    public function isZero(): bool
    {
        return bccomp($this->amount, '0', self::SCALE) === 0;
    }

    public function isNegative(): bool
    {
        return bccomp($this->amount, '0', self::SCALE) < 0;
    }

    public function isGreaterThan(self $other): bool
    {
        $this->assertSameCurrency($other);

        return bccomp($this->amount, $other->amount, self::SCALE) > 0;
    }

    public function isGreaterThanOrEqualTo(self $other): bool
    {
        $this->assertSameCurrency($other);

        return bccomp($this->amount, $other->amount, self::SCALE) >= 0;
    }

    public function value(): string
    {
        $stripped = rtrim(rtrim($this->amount, '0'), '.');

        return $stripped === '' || $stripped === '-' ? '0' : $stripped;
    }

    public function currency(): string
    {
        return $this->currencyCode;
    }

    public function compareTo(self $other): int
    {
        $this->assertSameCurrency($other);

        return bccomp($this->amount, $other->amount, self::SCALE);
    }

    public function equals(self $other): bool
    {
        return $this->currencyCode === $other->currencyCode && bccomp($this->amount, $other->amount, self::SCALE) === 0;
    }

    private function assertSameCurrency(self $other): void
    {
        Assertion::same($other->currencyCode, $this->currencyCode, "Currency mismatch: {$this->currencyCode} vs {$other->currencyCode}");
    }
}
