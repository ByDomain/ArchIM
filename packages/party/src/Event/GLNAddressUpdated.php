<?php

declare(strict_types=1);

namespace ArchIM\Party\Event;

use ArchIM\Party\Address\Address;
use ArchIM\Party\Address\AddressUseType;
use ArchIM\Party\Address\GLNAddress;
use ArchIM\Party\Address\GLNAddressDetails;
use ArchIM\Party\PublishedLanguage\AddressId;
use ArchIM\Party\PublishedLanguage\PartyId;
use ArchIM\Validity;
use Ecotone\Modelling\Attribute\NamedEvent;

#[NamedEvent(self::NAME)]
final readonly class GLNAddressUpdated implements AddressUpdatedEvent
{
    public const string NAME = 'party.gln_address_updated';

    /**
     * @param AddressUseType[] $useTypes
     */
    public function __construct(
        public AddressId $addressId,
        public PartyId $partyId,
        public GLNAddressDetails $details,
        public array $useTypes,
        public Validity $validity,
        public \DateTimeImmutable $updatedAt,
    ) {}

    public function partyId(): PartyId
    {
        return $this->partyId;
    }

    public function addressId(): AddressId
    {
        return $this->addressId;
    }

    public function address(): Address
    {
        return new GLNAddress(
            id: $this->addressId,
            partyId: $this->partyId,
            details: $this->details,
            useTypes: $this->useTypes,
            validity: $this->validity,
        );
    }
}
