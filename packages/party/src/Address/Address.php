<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Address;

use ByDomain\ArchIM\Party\PublishedLanguage\AddressId;
use ByDomain\ArchIM\Party\PublishedLanguage\PartyId;
use ByDomain\ArchIM\Validity;

abstract class Address implements AddressLifecycle
{
    private AddressId $id;
    private PartyId $partyId;

    /** @var AddressUseType[] */
    private array $useTypes;
    private Validity $validity;

    protected function __construct(
        AddressId $id,
        PartyId $partyId,
        array $useTypes,
        ?Validity $validity = null,
    ) {
        $this->id = $id;
        $this->partyId = $partyId;
        $this->useTypes = $useTypes;
        $this->validity = $validity ?? Validity::always();
    }

    public function id(): AddressId
    {
        return $this->id;
    }

    public function partyId(): PartyId
    {
        return $this->partyId;
    }

    /** @return AddressUseType[] */
    public function useTypes(): array
    {
        return $this->useTypes;
    }

    abstract public function addressDetails(): AddressDetails;

    public function validity(): Validity
    {
        return $this->validity;
    }

    public function isCurrentlyValid(): bool
    {
        return $this->validity->isCurrentlyValid();
    }

    public function isValidAt(\DateTimeImmutable $instant): bool
    {
        return $this->validity->isValidAt($instant);
    }

    public function equals(mixed $other): bool
    {
        if (!$other instanceof self) {
            return false;
        }

        return $this->id->equals($other->id)
            && $this->partyId->equals($other->partyId)
            && $this->addressDetails()->equals($other->addressDetails());
    }

    public function differsFrom(Address $newAddress): bool
    {
        return !$this->addressDetails()->equals($newAddress->addressDetails());
    }

    abstract public function isSameIdentityAs(Address $other): bool;

    abstract public function withId(AddressId $id): static;
}
