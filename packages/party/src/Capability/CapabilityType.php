<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Capability;

/**
 * Represents a type/category of capability.
 * Examples: "MedicalImaging", "GoodsDelivery", "SoftwareDevelopment".
 */
final readonly class CapabilityType
{
    public function __construct(public string $name)
    {
        if (empty(trim($name))) {
            throw new \InvalidArgumentException('Capability type name cannot be blank');
        }
    }

    public static function of(string $name): self
    {
        return new self($name);
    }

    public function asString(): string
    {
        return $this->name;
    }

    public function equals(CapabilityType $other): bool
    {
        return $this->name === $other->name;
    }
}
