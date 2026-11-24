<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\Feature;

/**
 * Defines the safe set of data types that can be used for product feature values.
 */
enum FeatureValueType: string
{
    case TEXT = 'TEXT';
    case INTEGER = 'INTEGER';
    case DECIMAL = 'DECIMAL';
    case DATE = 'DATE';
    case BOOLEAN = 'BOOLEAN';

    /**
     * Converts a string representation to the runtime type.
     */
    public function castFrom(string $value): mixed
    {
        return match ($this) {
            self::TEXT => $value,
            self::INTEGER => (int) $value,
            self::DECIMAL => $value, // stored as string (bcmath)
            self::DATE => new \DateTimeImmutable($value),
            self::BOOLEAN => filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? false,
        };
    }

    /**
     * Converts the runtime type to its string representation.
     */
    public function castTo(mixed $value): string
    {
        return match ($this) {
            self::TEXT => (string) $value,
            self::INTEGER => (string) $value,
            self::DECIMAL => (string) $value,
            self::DATE => ($value instanceof \DateTimeImmutable) ? $value->format('Y-m-d') : (string) $value,
            self::BOOLEAN => $value ? 'true' : 'false',
        };
    }

    /**
     * Checks if the given value is an instance of this type.
     */
    public function isInstance(mixed $value): bool
    {
        return match ($this) {
            self::TEXT => is_string($value),
            self::INTEGER => is_int($value),
            self::DECIMAL => is_string($value) && is_numeric($value),
            self::DATE => $value instanceof \DateTimeImmutable,
            self::BOOLEAN => is_bool($value),
        };
    }

    public function typeName(): string
    {
        return match ($this) {
            self::TEXT => 'string',
            self::INTEGER => 'integer',
            self::DECIMAL => 'decimal string',
            self::DATE => \DateTimeImmutable::class,
            self::BOOLEAN => 'boolean',
        };
    }
}
