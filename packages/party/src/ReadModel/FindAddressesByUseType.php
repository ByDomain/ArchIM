<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\ReadModel;

use ByDomain\ArchIM\Party\Address\AddressUseType;
use ByDomain\ArchIM\Party\PublishedLanguage\PartyId;

/** Addresses of the party for the given use, valid at `validAt` (now when null). */
final readonly class FindAddressesByUseType
{
    public function __construct(
        public PartyId $partyId,
        public AddressUseType $addressUseType,
        public ?\DateTimeImmutable $validAt = null,
    ) {}
}
