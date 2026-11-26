<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Infrastructure\Converter;

use ByDomain\ArchIM\Party\Address\AddressDetails;
use ByDomain\ArchIM\Party\Address\AddressType;
use ByDomain\ArchIM\Party\Address\AddressUseType;
use ByDomain\ArchIM\Party\Event\EmailAddressDefined;
use ByDomain\ArchIM\Party\Event\EmailAddressRemoved;
use ByDomain\ArchIM\Party\Event\EmailAddressUpdated;
use ByDomain\ArchIM\Party\Event\GeoAddressDefined;
use ByDomain\ArchIM\Party\Event\GeoAddressRemoved;
use ByDomain\ArchIM\Party\Event\GeoAddressUpdated;
use ByDomain\ArchIM\Party\Event\GLNAddressDefined;
use ByDomain\ArchIM\Party\Event\GLNAddressRemoved;
use ByDomain\ArchIM\Party\Event\GLNAddressUpdated;
use ByDomain\ArchIM\Party\Infrastructure\PersonalData\PersonalDataKeys;
use ByDomain\ArchIM\Party\Infrastructure\PersonalData\PersonalDataSeal;
use ByDomain\ArchIM\Party\PublishedLanguage\AddressId;
use ByDomain\ArchIM\Party\PublishedLanguage\PartyId;
use ByDomain\ArchIM\Validity;
use Ecotone\Messaging\Attribute\Converter;

/**
 * Hand-written converters of the events of the `addresses` stream for the event store. The details of an address
 * are sealed with the party's key (`PersonalDataSeal`); once it is forgotten they read as
 * `StoredValues::erasedAddressDetails()`.
 */
final readonly class AddressEventConverters
{
    private PersonalDataSeal $seal;

    public function __construct(PersonalDataKeys $keys)
    {
        $this->seal = new PersonalDataSeal($keys);
    }

    #[Converter]
    public function fromEmailAddressDefined(EmailAddressDefined $event): array
    {
        return $this->address($event->addressId, $event->partyId, $event->details, $event->useTypes, $event->validity, $event->definedAt);
    }

    #[Converter]
    public function toEmailAddressDefined(array $event): EmailAddressDefined
    {
        $partyId = PartyId::ofString($event['partyId']);

        return new EmailAddressDefined(
            AddressId::ofString($event['addressId']),
            $partyId,
            StoredValues::toEmailAddressDetails($this->details($partyId, $event['details'], AddressType::EMAIL)),
            StoredValues::toUseTypes($event['useTypes']),
            StoredValues::toValidity($event['validity']),
            StoredValues::toDate($event['at']),
        );
    }

    #[Converter]
    public function fromEmailAddressUpdated(EmailAddressUpdated $event): array
    {
        return $this->address($event->addressId, $event->partyId, $event->details, $event->useTypes, $event->validity, $event->updatedAt);
    }

    #[Converter]
    public function toEmailAddressUpdated(array $event): EmailAddressUpdated
    {
        $partyId = PartyId::ofString($event['partyId']);

        return new EmailAddressUpdated(
            AddressId::ofString($event['addressId']),
            $partyId,
            StoredValues::toEmailAddressDetails($this->details($partyId, $event['details'], AddressType::EMAIL)),
            StoredValues::toUseTypes($event['useTypes']),
            StoredValues::toValidity($event['validity']),
            StoredValues::toDate($event['at']),
        );
    }

    #[Converter]
    public function fromEmailAddressRemoved(EmailAddressRemoved $event): array
    {
        return ['addressId' => (string) $event->addressId, 'partyId' => (string) $event->partyId, 'at' => StoredValues::date($event->removedAt)];
    }

    #[Converter]
    public function toEmailAddressRemoved(array $event): EmailAddressRemoved
    {
        return new EmailAddressRemoved(AddressId::ofString($event['addressId']), PartyId::ofString($event['partyId']), StoredValues::toDate($event['at']));
    }

    #[Converter]
    public function fromGeoAddressDefined(GeoAddressDefined $event): array
    {
        return $this->address($event->addressId, $event->partyId, $event->details, $event->useTypes, $event->validity, $event->definedAt);
    }

    #[Converter]
    public function toGeoAddressDefined(array $event): GeoAddressDefined
    {
        $partyId = PartyId::ofString($event['partyId']);

        return new GeoAddressDefined(
            AddressId::ofString($event['addressId']),
            $partyId,
            StoredValues::toGeoAddressDetails($this->details($partyId, $event['details'], AddressType::GEO)),
            StoredValues::toUseTypes($event['useTypes']),
            StoredValues::toValidity($event['validity']),
            StoredValues::toDate($event['at']),
        );
    }

    #[Converter]
    public function fromGeoAddressUpdated(GeoAddressUpdated $event): array
    {
        return $this->address($event->addressId, $event->partyId, $event->details, $event->useTypes, $event->validity, $event->updatedAt);
    }

    #[Converter]
    public function toGeoAddressUpdated(array $event): GeoAddressUpdated
    {
        $partyId = PartyId::ofString($event['partyId']);

        return new GeoAddressUpdated(
            AddressId::ofString($event['addressId']),
            $partyId,
            StoredValues::toGeoAddressDetails($this->details($partyId, $event['details'], AddressType::GEO)),
            StoredValues::toUseTypes($event['useTypes']),
            StoredValues::toValidity($event['validity']),
            StoredValues::toDate($event['at']),
        );
    }

    #[Converter]
    public function fromGeoAddressRemoved(GeoAddressRemoved $event): array
    {
        return ['addressId' => (string) $event->addressId, 'partyId' => (string) $event->partyId, 'at' => StoredValues::date($event->removedAt)];
    }

    #[Converter]
    public function toGeoAddressRemoved(array $event): GeoAddressRemoved
    {
        return new GeoAddressRemoved(AddressId::ofString($event['addressId']), PartyId::ofString($event['partyId']), StoredValues::toDate($event['at']));
    }

    #[Converter]
    public function fromGLNAddressDefined(GLNAddressDefined $event): array
    {
        return $this->address($event->addressId, $event->partyId, $event->details, $event->useTypes, $event->validity, $event->definedAt);
    }

    #[Converter]
    public function toGLNAddressDefined(array $event): GLNAddressDefined
    {
        $partyId = PartyId::ofString($event['partyId']);

        return new GLNAddressDefined(
            AddressId::ofString($event['addressId']),
            $partyId,
            StoredValues::toGLNAddressDetails($this->details($partyId, $event['details'], AddressType::GLN)),
            StoredValues::toUseTypes($event['useTypes']),
            StoredValues::toValidity($event['validity']),
            StoredValues::toDate($event['at']),
        );
    }

    #[Converter]
    public function fromGLNAddressUpdated(GLNAddressUpdated $event): array
    {
        return $this->address($event->addressId, $event->partyId, $event->details, $event->useTypes, $event->validity, $event->updatedAt);
    }

    #[Converter]
    public function toGLNAddressUpdated(array $event): GLNAddressUpdated
    {
        $partyId = PartyId::ofString($event['partyId']);

        return new GLNAddressUpdated(
            AddressId::ofString($event['addressId']),
            $partyId,
            StoredValues::toGLNAddressDetails($this->details($partyId, $event['details'], AddressType::GLN)),
            StoredValues::toUseTypes($event['useTypes']),
            StoredValues::toValidity($event['validity']),
            StoredValues::toDate($event['at']),
        );
    }

    #[Converter]
    public function fromGLNAddressRemoved(GLNAddressRemoved $event): array
    {
        return ['addressId' => (string) $event->addressId, 'partyId' => (string) $event->partyId, 'at' => StoredValues::date($event->removedAt)];
    }

    #[Converter]
    public function toGLNAddressRemoved(array $event): GLNAddressRemoved
    {
        return new GLNAddressRemoved(AddressId::ofString($event['addressId']), PartyId::ofString($event['partyId']), StoredValues::toDate($event['at']));
    }

    /**
     * @param AddressUseType[] $useTypes
     *
     * @return array<string, mixed>
     */
    private function address(AddressId $addressId, PartyId $partyId, AddressDetails $details, array $useTypes, Validity $validity, \DateTimeImmutable $at): array
    {
        return [
            'addressId' => (string) $addressId,
            'partyId' => (string) $partyId,
            'details' => $this->seal->seal($partyId, StoredValues::addressDetails($details)),
            'useTypes' => StoredValues::useTypes($useTypes),
            'validity' => StoredValues::validity($validity),
            'at' => StoredValues::date($at),
        ];
    }

    /**
     * @param array<string, mixed> $stored
     *
     * @return array<string, string>
     */
    private function details(PartyId $partyId, array $stored, AddressType $type): array
    {
        return $this->seal->open($partyId, $stored) ?? StoredValues::erasedAddressDetails($type);
    }
}
