<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Ordering\PublishedLanguage;

final readonly class OrderLineSpecification
{
    /** @var array<string, mixed> */
    public array $attributes;

    public function __construct(array $attributes = [])
    {
        $this->attributes = $attributes;
    }

    public function __toString(): string
    {
        return 'OrderLineSpecification: ' . json_encode($this->attributes, JSON_THROW_ON_ERROR);
    }

    public static function empty(): self
    {
        return new self([]);
    }

    public static function of(array|string $keyOrAttributes, ?string $value = null): self
    {
        if (is_array($keyOrAttributes)) {
            return new self($keyOrAttributes);
        }

        return new self([$keyOrAttributes => $value]);
    }

    public function with(string $key, mixed $value): self
    {
        return new self(array_merge($this->attributes, [$key => $value]));
    }

    public function get(string $key): mixed
    {
        return $this->attributes[$key] ?? null;
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->attributes);
    }

    public function features(): array
    {
        return array_filter(
            $this->attributes,
            static fn(mixed $v, string $k) => !str_starts_with($k, 'component.')
                && !str_starts_with($k, '_')
                && !str_contains($k, '.'),
            ARRAY_FILTER_USE_BOTH,
        );
    }

    public function components(): array
    {
        $prefix = 'component.';
        $result = [];

        foreach ($this->attributes as $k => $v) {
            if (str_starts_with($k, $prefix)) {
                $result[substr($k, strlen($prefix))] = $v;
            }
        }

        return $result;
    }

    public function preferences(): array
    {
        $result = [];
        foreach ($this->attributes as $k => $v) {
            if (str_starts_with($k, '_')) {
                $result[substr($k, 1)] = $v;
            }
        }

        return $result;
    }
}
