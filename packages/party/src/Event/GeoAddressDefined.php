<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Event;

use ByDomain\ArchIM\Party\Address\Address;
use ByDomain\ArchIM\Party\Address\AddressUseType;
use ByDomain\ArchIM\Party\Address\GeoAddress;
use ByDomain\ArchIM\Party\Address\GeoAddressDetails;
use ByDomain\ArchIM\Party\PublishedLanguage\AddressId;
use ByDomain\ArchIM\Party\PublishedLanguage\PartyId;
use ByDomain\ArchIM\Validity;
use Ecotone\Modelling\Attribute\NamedEvent;

#[NamedEvent(self::NAME)]
final readonly class GeoAddressDefined implements AddressDefinedEvent
{
    public const string NAME = 'party.geo_address_defined';

    /**
     * @param AddressUseType[] $useTypes
     */
    public function __construct(
        public AddressId $addressId,
        public PartyId $partyId,
        public GeoAddressDetails $details,
        public array $useTypes,
        public Validity $validity,
        public \DateTimeImmutable $definedAt,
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
        return new GeoAddress(
            id: $this->addressId,
            partyId: $this->partyId,
            geoAddressDetails: $this->details,
            useTypes: $this->useTypes,
            validity: $this->validity,
        );
    }
}
