<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Ordering\PublishedLanguage;

use Assert\Assertion;
use ByDomain\ArchIM\Ordering\PublishedLanguage\Address\AddressFactory;

final readonly class Addresses
{
    /** @var Address[] */
    private array $addresses;

    /**
     * @param Address[] $addresses
     */
    private function __construct(array $addresses)
    {
        Assertion::allIsInstanceOf($addresses, Address::class);

        $this->addresses = array_values($addresses);
    }

    public static function of(Address ...$addresses): self
    {
        return new self($addresses);
    }

    public static function empty(): self
    {
        return new self([]);
    }

    public static function fromArray(array $addresses): self
    {
        return new self(array_map(
            static fn(array $address): Address => AddressFactory::create($address),
            $addresses,
        ));
    }

    public function toArray(): array
    {
        return array_map(static fn(Address $address): array => [
            'type' => $address->type(),
            'address' => $address->toArray(),
        ], $this->addresses);
    }

    /**
     * @return Address[]
     */
    public function all(): array
    {
        return $this->addresses;
    }

    /**
     * @return Address[]
     */
    public function ofType(string $type): array
    {
        return array_values(array_filter($this->addresses, static fn(Address $address): bool => $type === $address->type()));
    }

    public function firstOfType(string $type): ?Address
    {
        return array_find($this->addresses, static fn(Address $address): bool => $type === $address->type());
    }

    public function isEmpty(): bool
    {
        return $this->addresses === [];
    }
}
