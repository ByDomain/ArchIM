<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\ReadModel;

use ByDomain\ArchIM\Party\Address\AddressType;
use ByDomain\ArchIM\Party\PublishedLanguage\PartyId;

/** Addresses of the party of the given type, valid at `validAt` (now when null). */
final readonly class FindAddressesByType
{
    public function __construct(
        public PartyId $partyId,
        public AddressType $addressType,
        public ?\DateTimeImmutable $validAt = null,
    ) {}
}
