<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\Feature\Constraint;

use Assert\Assertion;
use ByDomain\ArchIM\Product\Feature\FeatureValueType;

/**
 * Validates text values against a regular expression pattern.
 */
final class RegexConstraint extends AbstractFeatureValueConstraint
{
    final public const string TYPE = 'REGEX';

    public function __construct(private readonly string $pattern)
    {
        Assertion::notEmpty($pattern, 'Pattern cannot be empty');
    }

    public static function of(string $pattern): self
    {
        return new self($pattern);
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
        if (!is_string($value)) {
            return false;
        }

        return (bool) preg_match('/' . str_replace('/', '\/', $this->pattern) . '/', $value);
    }

    public function desc(): string
    {
        return 'text matching pattern: ' . $this->pattern;
    }

    public function pattern(): string
    {
        return $this->pattern;
    }
}
