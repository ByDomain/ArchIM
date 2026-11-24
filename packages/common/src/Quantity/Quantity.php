<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Quantity;

use Assert\Assertion;

/**
 * An amount with a unit of measurement, e.g. 100 kg, 4 pcs, 25.5 m².
 * The amount is kept as a decimal string to avoid floating-point errors.
 */
final readonly class Quantity implements \Stringable
{
    private const int SCALE = 10;

    public function __construct(
        public string $amount,
        public Unit $unit,
    ) {
        Assertion::numeric($amount, 'Amount must be numeric');
        Assertion::true(bccomp($amount, '0', self::SCALE) >= 0, 'Amount cannot be negative');
    }

    public static function of(string|int $amount, Unit $unit): self
    {
        return new self((string) $amount, $unit);
    }

    /** @param array{amount: string, unit: array{symbol: string, name: string}} $quantity */
    public static function fromArray(array $quantity): self
    {
        return new self($quantity['amount'], Unit::of($quantity['unit']['symbol'], $quantity['unit']['name']));
    }

    /** @return array{amount: string, unit: array{symbol: string, name: string}} */
    public function toArray(): array
    {
        return ['amount' => $this->amount, 'unit' => ['symbol' => $this->unit->symbol, 'name' => $this->unit->name]];
    }

    public function add(self $other): self
    {
        $this->assertSameUnit($other, 'add');

        return new self(bcadd($this->amount, $other->amount, self::SCALE), $this->unit);
    }

    public function subtract(self $other): self
    {
        $this->assertSameUnit($other, 'subtract');

        return new self(bcsub($this->amount, $other->amount, self::SCALE), $this->unit);
    }

    public function multiply(string|int $factor): self
    {
        return new self(bcmul($this->amount, (string) $factor, self::SCALE), $this->unit);
    }

    public function equals(self $other): bool
    {
        return bccomp($this->amount, $other->amount, self::SCALE) === 0 && $this->unit->equals($other->unit);
    }

    public function __toString(): string
    {
        return $this->amount . ' ' . $this->unit;
    }

    private function assertSameUnit(self $other, string $operation): void
    {
        Assertion::true(
            $this->unit->equals($other->unit),
            \sprintf('Cannot %s quantities with different units: %s and %s', $operation, $this->unit, $other->unit),
        );
    }
}
