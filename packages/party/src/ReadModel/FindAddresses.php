<?php

declare(strict_types=1);

namespace ArchIM\Party\ReadModel;

use ArchIM\Party\Address\AddressType;
use ArchIM\Party\Address\AddressUseType;
use ArchIM\Party\PublishedLanguage\PartyId;

/**
 * Every address the party has, whatever its validity, or only those valid at `validAt`; of a type and for a use, when
 * given.
 */
final readonly class FindAddresses
{
    public function __construct(
        public PartyId $partyId,
        public ?AddressType $addressType = null,
        public ?AddressUseType $addressUseType = null,
        public ?\DateTimeImmutable $validAt = null,
    ) {}
}
