<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Quantity;

use Assert\InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class QuantityTest extends TestCase
{
    #[Test]
    public function adds_quantities_of_the_same_unit(): void
    {
        $sum = Quantity::of('1.5', Unit::kilograms())->add(Quantity::of(2, Unit::kilograms()));

        self::assertTrue($sum->equals(Quantity::of('3.5', Unit::kilograms())));
    }

    #[Test]
    public function multiplies_a_component_quantity(): void
    {
        $perAssembly = Quantity::of(4, Unit::pieces());

        self::assertTrue($perAssembly->multiply(3)->equals(Quantity::of(12, Unit::pieces())));
    }

    #[Test]
    public function refuses_to_add_different_units(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Quantity::of(1, Unit::kilograms())->add(Quantity::of(1, Unit::liters()));
    }

    #[Test]
    public function refuses_a_negative_amount(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Quantity::of(-1, Unit::pieces());
    }

    #[Test]
    public function refuses_a_blank_unit_symbol(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Unit::of(' ', 'pieces');
    }

    #[Test]
    public function round_trips_through_its_array_form(): void
    {
        $quantity = Quantity::of('2.5', Unit::kilograms());

        self::assertTrue(Quantity::fromArray($quantity->toArray())->equals($quantity));
    }
}
