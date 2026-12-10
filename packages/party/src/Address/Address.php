<?php

declare(strict_types=1);

namespace ArchIM\Party\Address;

use ArchIM\Party\PublishedLanguage\AddressId;
use ArchIM\Party\PublishedLanguage\PartyId;
use ArchIM\Validity;

/**
 * An address of a party, identified by its id (`AddressId`), which the client chooses: a party has as many addresses of
 * each kind as it needs, such as a billing and a shipping one.
 */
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
        // each use once, in the order first given: the uses are a set
        $this->useTypes = array_values(array_unique($useTypes, \SORT_REGULAR));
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

    public function isValidAt(\DateTimeImmutable $instant): bool
    {
        return $this->validity->isValidAt($instant);
    }

    /**
     * The same address as the other in everything a client can change: its details (of one kind only), use types
     * (whatever their order) and validity. Setting an address again as it is records nothing.
     */
    public function isSameAs(Address $other): bool
    {
        $uses = static fn(Address $address): array => array_map(static fn(AddressUseType $use): string => $use->value, $address->useTypes);
        $mine = $uses($this);
        $theirs = $uses($other);
        sort($mine);
        sort($theirs);

        return $this->addressDetails()->equals($other->addressDetails())
            && $mine === $theirs
            && $this->validity->equals($other->validity);
    }
}
