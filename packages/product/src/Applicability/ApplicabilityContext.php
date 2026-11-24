<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\Applicability;

/**
 * Context for evaluating applicability constraints.
 * Generic key-value map representing the situation in which we check applicability.
 */
final readonly class ApplicabilityContext
{
    /** @var array<string, string> */
    private array $parameters;

    /** @param array<string, string> $parameters */
    private function __construct(array $parameters)
    {
        $this->parameters = $parameters;
    }

    public function __toString(): string
    {
        return 'ApplicabilityContext' . json_encode($this->parameters, JSON_THROW_ON_ERROR);
    }

    public static function empty(): self
    {
        return new self([]);
    }

    /** @param null|array<string, string> $parameters */
    public static function of(?array $parameters): self
    {
        return new self($parameters ?? []);
    }

    public function get(string $key): ?string
    {
        return $this->parameters[$key] ?? null;
    }

    public function getOrDefault(string $key, string $defaultValue): string
    {
        return $this->parameters[$key] ?? $defaultValue;
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->parameters);
    }

    /** @return array<string, string> */
    public function toArray(): array
    {
        return $this->parameters;
    }
}
