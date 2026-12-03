<?php

declare(strict_types=1);

namespace ArchIM\Party\ReadModel;

use ArchIM\Party\Address\AddressType;
use ArchIM\Party\PublishedLanguage\PartyId;

/** Addresses of the party of the given type, valid at `validAt` (now when null). */
final readonly class FindAddressesByType
{
    public function __construct(
        public PartyId $partyId,
        public AddressType $addressType,
        public ?\DateTimeImmutable $validAt = null,
    ) {}
}
