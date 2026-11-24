<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Address;

use ByDomain\ArchIM\Party\Event\AddressDefinedEvent;
use ByDomain\ArchIM\Party\Event\AddressRemovedEvent;
use ByDomain\ArchIM\Party\Event\AddressUpdatedEvent;
use ByDomain\ArchIM\Party\Event\GeoAddressDefined;
use ByDomain\ArchIM\Party\Event\GeoAddressRemoved;
use ByDomain\ArchIM\Party\Event\GeoAddressUpdated;
use ByDomain\ArchIM\Party\PublishedLanguage\AddressId;
use ByDomain\ArchIM\Party\PublishedLanguage\PartyId;
use ByDomain\ArchIM\Validity;
use ByDomain\ArchIM\ZipCode;

final class GeoAddress extends Address
{
    private GeoAddressDetails $geoAddressDetails;

    public function __construct(
        AddressId $id,
        PartyId $partyId,
        GeoAddressDetails $geoAddressDetails,
        array $useTypes,
        ?Validity $validity = null,
    ) {
        parent::__construct($id, $partyId, $useTypes, $validity);
        $this->geoAddressDetails = $geoAddressDetails;
    }

    public function __toString(): string
    {
        return sprintf(
            'GeoAddress[id=%s, partyId=%s, geoAddressDetails=%s]',
            $this->id(),
            $this->partyId(),
            json_encode($this->geoAddressDetails),
        );
    }

    public function toAddressDefinedEvent(\DateTimeImmutable $at): AddressDefinedEvent
    {
        return new GeoAddressDefined(
            addressId: $this->id(),
            partyId: $this->partyId(),
            details: $this->geoAddressDetails,
            useTypes: $this->useTypes(),
            validity: $this->validity(),
            definedAt: $at,
        );
    }

    public function toAddressUpdatedEvent(\DateTimeImmutable $at): AddressUpdatedEvent
    {
        return new GeoAddressUpdated(
            addressId: $this->id(),
            partyId: $this->partyId(),
            details: $this->geoAddressDetails,
            useTypes: $this->useTypes(),
            validity: $this->validity(),
            updatedAt: $at,
        );
    }

    public function toAddressRemovedEvent(\DateTimeImmutable $at): AddressRemovedEvent
    {
        return new GeoAddressRemoved(
            addressId: $this->id(),
            partyId: $this->partyId(),
            removedAt: $at,
        );
    }

    public function name(): string
    {
        return $this->geoAddressDetails->name;
    }

    public function street(): string
    {
        return $this->geoAddressDetails->street;
    }

    public function building(): string
    {
        return $this->geoAddressDetails->building;
    }

    public function flat(): string
    {
        return $this->geoAddressDetails->flat;
    }

    public function city(): string
    {
        return $this->geoAddressDetails->city;
    }

    public function zip(): ZipCode
    {
        return $this->geoAddressDetails->zip;
    }

    public function country(): string
    {
        return $this->geoAddressDetails->country;
    }

    public function addressDetails(): AddressDetails
    {
        return $this->geoAddressDetails;
    }

    public function isSameIdentityAs(Address $other): bool
    {
        return $other instanceof self;
    }

    public function withId(AddressId $id): static
    {
        return new self($id, $this->partyId(), $this->geoAddressDetails, $this->useTypes(), $this->validity());
    }
}
