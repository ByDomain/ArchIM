<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\Feature;

/**
 * ProductFeatureInstance represents a specific feature (such as color) and its value (e.g., blue).
 */
final readonly class ProductFeatureInstance
{
    public function __construct(
        private ProductFeatureType $featureType,
        private mixed $value,
    ) {
        $featureType->validateValue($value);
    }

    public function __toString(): string
    {
        return sprintf('ProductFeatureInstance{%s=%s}', $this->featureType->name(), $this->value);
    }

    public static function of(ProductFeatureType $featureType, mixed $value): self
    {
        return new self($featureType, $value);
    }

    public static function fromString(ProductFeatureType $featureType, string $stringValue): self
    {
        $parsedValue = $featureType->constraint()->fromString($stringValue);

        return new self($featureType, $parsedValue);
    }

    public function featureType(): ProductFeatureType
    {
        return $this->featureType;
    }

    public function value(): mixed
    {
        return $this->value;
    }

    public function valueAsString(): string
    {
        return $this->featureType->constraint()->toString($this->value);
    }

    public function asString(): string
    {
        if (!is_string($this->value)) {
            throw new \LogicException(
                sprintf(
                    "Feature '%s' value is not a string (type: %s)",
                    $this->featureType->name(),
                    get_debug_type($this->value),
                ),
            );
        }

        return $this->value;
    }

    public function asInt(): int
    {
        if (!is_int($this->value)) {
            throw new \LogicException(
                sprintf(
                    "Feature '%s' value is not an integer (type: %s)",
                    $this->featureType->name(),
                    get_debug_type($this->value),
                ),
            );
        }

        return $this->value;
    }

    public function asDecimal(): string
    {
        if (!is_string($this->value) || !is_numeric($this->value)) {
            throw new \LogicException(
                sprintf(
                    "Feature '%s' value is not a decimal (type: %s)",
                    $this->featureType->name(),
                    get_debug_type($this->value),
                ),
            );
        }

        return $this->value;
    }

    public function asDate(): \DateTimeImmutable
    {
        if (!$this->value instanceof \DateTimeImmutable) {
            throw new \LogicException(
                sprintf(
                    "Feature '%s' value is not a date (type: %s)",
                    $this->featureType->name(),
                    get_debug_type($this->value),
                ),
            );
        }

        return $this->value;
    }

    public function asBoolean(): bool
    {
        if (!is_bool($this->value)) {
            throw new \LogicException(
                sprintf(
                    "Feature '%s' value is not a boolean (type: %s)",
                    $this->featureType->name(),
                    get_debug_type($this->value),
                ),
            );
        }

        return $this->value;
    }

    public function isOfType(ProductFeatureType $type): bool
    {
        return $this->featureType->equals($type);
    }

    public function equals(self $other): bool
    {
        return $this->featureType->equals($other->featureType) && $this->value === $other->value;
    }
}
