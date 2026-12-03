<?php

declare(strict_types=1);

namespace ArchIM\Party\ReadModel;

use ArchIM\Party\Address\AddressType;
use ArchIM\Party\Address\AddressUseType;
use ArchIM\Party\PublishedLanguage\AddressId;
use ArchIM\Party\PublishedLanguage\PartyId;

final readonly class AddressRecord
{
    /**
     * @param list<AddressUseType> $useTypes
     * @param array<string, string> $details EMAIL: {email}; GEO: {name, street, building, flat, city, zip, country}; GLN: {gln}
     */
    public function __construct(
        public AddressId $addressId,
        public PartyId $partyId,
        public AddressType $type,
        public array $useTypes,
        public array $details,
        public ?\DateTimeImmutable $validFrom = null,
        public ?\DateTimeImmutable $validTo = null,
    ) {}
}
