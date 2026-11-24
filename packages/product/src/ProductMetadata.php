<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product;

/**
 * ProductMetadata represents static, unchanging properties of a ProductType.
 * These are simple key-value pairs that describe fixed characteristics of the product type.
 *
 * Examples:
 * - category: "coffee", "electronics", "clothing"
 * - seasonal: "true", "false"
 * - brand: "Apple", "Samsung"
 */
final readonly class ProductMetadata
{
    /** @var array<string, string> */
    private array $data;

    /** @param array<string, string> $data */
    private function __construct(array $data)
    {
        $this->data = $data;
    }

    public function __toString(): string
    {
        return 'ProductMetadata' . json_encode($this->data, JSON_THROW_ON_ERROR);
    }

    public static function empty(): self
    {
        return new self([]);
    }

    /** @param null|array<string, string> $data */
    public static function of(?array $data): self
    {
        return new self($data ?? []);
    }

    public function get(string $key): ?string
    {
        return $this->data[$key] ?? null;
    }

    public function getOrDefault(string $key, string $defaultValue): string
    {
        return $this->data[$key] ?? $defaultValue;
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->data);
    }

    /** @return array<string, string> */
    public function toArray(): array
    {
        return $this->data;
    }

    public function with(string $key, string $value): self
    {
        $newData = $this->data;
        $newData[$key] = $value;

        return new self($newData);
    }
}
