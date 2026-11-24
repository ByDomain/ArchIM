<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Ordering\PublishedLanguage;

use Assert\Assertion;

final readonly class Identifiers
{
    /** @var Identifier[] */
    private array $identifiers;

    /**
     * @param Identifier[] $identifiers
     */
    private function __construct(array $identifiers)
    {
        Assertion::allIsInstanceOf($identifiers, Identifier::class);

        $this->identifiers = array_values($identifiers);
    }

    public static function of(Identifier ...$identifiers): self
    {
        return new self($identifiers);
    }

    public static function empty(): self
    {
        return new self([]);
    }

    public static function fromArray(array $identifiers): self
    {
        return new self(array_map(
            static fn(array $identifier): Identifier => Identifier::fromArray($identifier),
            $identifiers,
        ));
    }

    public function toArray(): array
    {
        return array_map(static fn(Identifier $identifier): array => $identifier->toArray(), $this->identifiers);
    }

    /**
     * @return Identifier[]
     */
    public function all(): array
    {
        return $this->identifiers;
    }

    /**
     * @return Identifier[]
     */
    public function ofType(string $type): array
    {
        return array_values(array_filter($this->identifiers, static fn(Identifier $identifier): bool => $type === $identifier->type));
    }

    public function firstOfType(string $type): ?Identifier
    {
        return array_find($this->identifiers, static fn(Identifier $identifier): bool => $type === $identifier->type);
    }

    public function isEmpty(): bool
    {
        return $this->identifiers === [];
    }
}
