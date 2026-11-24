<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Ordering\PublishedLanguage;

use Assert\Assertion;

/**
 * The party as the orderer knew it when ordering. Ordering keeps the snapshot and does not depend on Party: `partyId`
 * is the identifier of the party in the Party module, kept as text.
 */
final readonly class PartySnapshot
{
    public Addresses $addresses;

    public Identifiers $identifiers;

    public function __construct(
        public string $partyId,
        public string $name,
        ?Addresses $addresses = null,
        ?Identifiers $identifiers = null,
    ) {
        Assertion::notBlank(trim($partyId), 'Party id cannot be empty');
        Assertion::notEmpty($name, 'Party name cannot be empty');

        $this->addresses = $addresses ?? Addresses::empty();
        $this->identifiers = $identifiers ?? Identifiers::empty();
    }

    public static function of(string $partyId, string $name, Address ...$addresses): self
    {
        return new self($partyId, $name, Addresses::of(...$addresses));
    }

    /** @param array{partyId: string, name: string, addresses: array<array-key, mixed>, identifiers?: array<array-key, mixed>} $array */
    public static function fromArray(array $array): self
    {
        return new self(
            $array['partyId'],
            $array['name'],
            Addresses::fromArray($array['addresses']),
            Identifiers::fromArray($array['identifiers'] ?? []),
        );
    }

    /** @return array{partyId: string, name: string, addresses: array<array-key, mixed>, identifiers: array<array-key, mixed>} */
    public function toArray(): array
    {
        return [
            'partyId' => $this->partyId,
            'name' => $this->name,
            'addresses' => $this->addresses->toArray(),
            'identifiers' => $this->identifiers->toArray(),
        ];
    }
}
