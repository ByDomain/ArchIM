<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\Feature\Constraint;

use Assert\Assertion;
use ByDomain\ArchIM\Product\Feature\FeatureValueType;

/**
 * Restricts text values to a predefined set of allowed values.
 */
final class AllowedValuesConstraint extends AbstractFeatureValueConstraint
{
    final public const string TYPE = 'ALLOWED_VALUES';

    /** @var string[] */
    private readonly array $allowedValues;

    public function __construct(array $allowedValues)
    {
        Assertion::notEmpty($allowedValues, 'Allowed values cannot be empty');
        Assertion::allString($allowedValues, 'Allowed values must be strings only');

        $this->allowedValues = array_values(array_unique($allowedValues));
    }

    public static function of(string ...$values): self
    {
        return new self($values);
    }

    public function valueType(): FeatureValueType
    {
        return FeatureValueType::TEXT;
    }

    public function type(): string
    {
        return self::TYPE;
    }

    public function isValid(mixed $value): bool
    {
        return is_string($value) && in_array($value, $this->allowedValues, true);
    }

    public function desc(): string
    {
        return 'one of: {' . implode(', ', $this->allowedValues) . '}';
    }

    public function allowedValues(): array
    {
        return $this->allowedValues;
    }
}
