<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\ReadModel;

use ByDomain\ArchIM\Party\Address\AddressUseType;
use ByDomain\ArchIM\Party\PublishedLanguage\AddressId;
use ByDomain\ArchIM\Party\PublishedLanguage\PartyId;

final readonly class AddressRecord
{
    /**
     * @param AddressUseType[] $addressUseTypes
     */
    public function __construct(
        public AddressId $addressId,
        public PartyId $partyId,
        public string $addressType,
        public string $addressValue,
        public array $addressUseTypes,
    ) {}
}
