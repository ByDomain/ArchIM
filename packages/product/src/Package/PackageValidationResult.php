<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\Package;

use Assert\Assertion;

/**
 * Result of package validation - either success or failure with error messages.
 */
final readonly class PackageValidationResult
{
    /** @param string[] $errors */
    public function __construct(
        private bool $valid,
        private array $errors,
    ) {
        Assertion::allString($errors, 'Errors must be strings only');
    }

    public static function success(): self
    {
        return new self(true, []);
    }

    public static function failure(array|string $error): self
    {
        return new self(false, is_array($error) ? $error : [$error]);
    }

    public function isValid(): bool
    {
        return $this->valid;
    }

    /** @return string[] */
    public function errors(): array
    {
        return $this->errors;
    }
}
