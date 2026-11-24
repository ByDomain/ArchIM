<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Address;

use ByDomain\ArchIM\Party\Event\AddressDefinedEvent;
use ByDomain\ArchIM\Party\Event\AddressRemovedEvent;
use ByDomain\ArchIM\Party\Event\AddressUpdatedEvent;
use ByDomain\ArchIM\Party\Event\EmailAddressDefined;
use ByDomain\ArchIM\Party\Event\EmailAddressRemoved;
use ByDomain\ArchIM\Party\Event\EmailAddressUpdated;
use ByDomain\ArchIM\Party\PublishedLanguage\AddressId;
use ByDomain\ArchIM\Party\PublishedLanguage\PartyId;
use ByDomain\ArchIM\Validity;

final class EmailAddress extends Address
{
    public function __construct(
        AddressId $id,
        PartyId $partyId,
        private readonly EmailAddressDetails $details,
        array $useTypes,
        ?Validity $validity = null,
    ) {
        parent::__construct($id, $partyId, $useTypes, $validity);
    }

    public function addressDetails(): AddressDetails
    {
        return $this->details;
    }

    public function isSameIdentityAs(Address $other): bool
    {
        return $other instanceof self && $this->addressDetails()->equals($other->addressDetails());
    }

    public function withId(AddressId $id): static
    {
        return new self($id, $this->partyId(), $this->details, $this->useTypes(), $this->validity());
    }

    public function toAddressDefinedEvent(\DateTimeImmutable $at): AddressDefinedEvent
    {
        return new EmailAddressDefined(
            addressId: $this->id(),
            partyId: $this->partyId(),
            details: $this->details,
            useTypes: $this->useTypes(),
            validity: $this->validity(),
            definedAt: $at,
        );
    }

    public function toAddressUpdatedEvent(\DateTimeImmutable $at): AddressUpdatedEvent
    {
        return new EmailAddressUpdated(
            addressId: $this->id(),
            partyId: $this->partyId(),
            details: $this->details,
            useTypes: $this->useTypes(),
            validity: $this->validity(),
            updatedAt: $at,
        );
    }

    public function toAddressRemovedEvent(\DateTimeImmutable $at): AddressRemovedEvent
    {
        return new EmailAddressRemoved(
            addressId: $this->id(),
            partyId: $this->partyId(),
            removedAt: $at,
        );
    }
}
