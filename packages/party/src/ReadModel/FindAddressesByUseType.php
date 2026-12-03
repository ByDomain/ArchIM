<?php

declare(strict_types=1);

namespace ArchIM\Party\ReadModel;

use ArchIM\Party\Address\AddressUseType;
use ArchIM\Party\PublishedLanguage\PartyId;

/** Addresses of the party for the given use, valid at `validAt` (now when null). */
final readonly class FindAddressesByUseType
{
    public function __construct(
        public PartyId $partyId,
        public AddressUseType $addressUseType,
        public ?\DateTimeImmutable $validAt = null,
    ) {}
}
