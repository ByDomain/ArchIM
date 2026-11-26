<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Infrastructure\Converter;

use ByDomain\ArchIM\GlobalLocationNumber;
use ByDomain\ArchIM\Party\Address\AddressDetails;
use ByDomain\ArchIM\Party\Address\AddressType;
use ByDomain\ArchIM\Party\Address\AddressUseType;
use ByDomain\ArchIM\Party\Address\EmailAddressDetails;
use ByDomain\ArchIM\Party\Address\GeoAddressDetails;
use ByDomain\ArchIM\Party\Address\GLNAddressDetails;
use ByDomain\ArchIM\Party\Organization\OrganizationName;
use ByDomain\ArchIM\Party\Organization\OrganizationNameUse;
use ByDomain\ArchIM\Party\PublishedLanguage\PartyId;
use ByDomain\ArchIM\Party\RegisteredIdentifier\PassportNumber;
use ByDomain\ArchIM\Party\RegisteredIdentifier\Pesel;
use ByDomain\ArchIM\Party\RegisteredIdentifier\RegisteredIdentifier;
use ByDomain\ArchIM\Party\RegisteredIdentifier\RegisteredIdentifierType;
use ByDomain\ArchIM\Party\RegisteredIdentifier\TaxNumber;
use ByDomain\ArchIM\Party\RegisteredIdentifier\TextualRegisteredIdentifier;
use ByDomain\ArchIM\Party\Roles\PartyRole;
use ByDomain\ArchIM\Party\Roles\Role;
use ByDomain\ArchIM\Validity;
use ByDomain\ArchIM\ZipCode;

/**
 * The stored shape of the values inside Party's private events, shared by the hand-written event converters. Dates are
 * ISO 8601 with microseconds; an open start or end of a validity is stored as null, as in the public events.
 *
 * @internal
 */
final class StoredValues
{
    public const string DATE_FORMAT = 'Y-m-d\TH:i:s.uP';

    public static function date(\DateTimeImmutable $date): string
    {
        return $date->format(self::DATE_FORMAT);
    }

    public static function toDate(string $date): \DateTimeImmutable
    {
        $parsed = \DateTimeImmutable::createFromFormat(self::DATE_FORMAT, $date);
        if ($parsed === false) {
            throw new \InvalidArgumentException('Not a stored date: ' . $date);
        }

        return $parsed;
    }

    /** @return array{validFrom: ?string, validTo: ?string} */
    public static function validity(Validity $validity): array
    {
        return [
            'validFrom' => $validity->validFrom == Validity::always()->validFrom ? null : self::date($validity->validFrom),
            'validTo' => $validity->validTo == Validity::always()->validTo ? null : self::date($validity->validTo),
        ];
    }

    /** @param array{validFrom: ?string, validTo: ?string} $validity */
    public static function toValidity(array $validity): Validity
    {
        return Validity::between(
            $validity['validFrom'] === null ? null : self::toDate($validity['validFrom']),
            $validity['validTo'] === null ? null : self::toDate($validity['validTo']),
        );
    }

    /**
     * @param Role[] $roles
     *
     * @return list<string>
     */
    public static function roles(array $roles): array
    {
        return array_values(array_map(static fn(Role $role): string => (string) $role, $roles));
    }

    /**
     * @param list<string> $roles
     *
     * @return list<Role>
     */
    public static function toRoles(array $roles): array
    {
        return array_map(Role::of(...), $roles);
    }

    /** @return array{type: string, value: string, validity: array{validFrom: ?string, validTo: ?string}} */
    public static function registeredIdentifier(RegisteredIdentifier $identifier): array
    {
        return ['type' => $identifier->type()->value, 'value' => (string) $identifier, 'validity' => self::validity($identifier->validity())];
    }

    /** @param array{type: string, value: string, validity: array{validFrom: ?string, validTo: ?string}} $identifier */
    public static function toRegisteredIdentifier(array $identifier): RegisteredIdentifier
    {
        return match (RegisteredIdentifierType::from($identifier['type'])) {
            RegisteredIdentifierType::PASSPORT => new PassportNumber($identifier['value'], self::toValidity($identifier['validity'])),
            RegisteredIdentifierType::PESEL => new Pesel($identifier['value']),
            RegisteredIdentifierType::VAT => new TaxNumber($identifier['value']),
            RegisteredIdentifierType::TEXT => new TextualRegisteredIdentifier($identifier['value'], self::toValidity($identifier['validity'])),
        };
    }

    /** @return array{value: string, use: string, validity: array{validFrom: ?string, validTo: ?string}} */
    public static function organizationName(OrganizationName $name): array
    {
        return ['value' => $name->value, 'use' => $name->use->value, 'validity' => self::validity($name->validity)];
    }

    /** @param array{value: string, use: string, validity: array{validFrom: ?string, validTo: ?string}} $name */
    public static function toOrganizationName(array $name): OrganizationName
    {
        return new OrganizationName($name['value'], OrganizationNameUse::from($name['use']), self::toValidity($name['validity']));
    }

    /** @return array{partyId: string, role: string} */
    public static function partyRole(PartyRole $partyRole): array
    {
        return ['partyId' => (string) $partyRole->partyId, 'role' => (string) $partyRole->role];
    }

    /** @param array{partyId: string, role: string} $partyRole */
    public static function toPartyRole(array $partyRole): PartyRole
    {
        return new PartyRole(PartyId::ofString($partyRole['partyId']), Role::of($partyRole['role']));
    }

    /**
     * @param AddressUseType[] $useTypes
     *
     * @return list<string>
     */
    public static function useTypes(array $useTypes): array
    {
        return array_values(array_map(static fn(AddressUseType $useType): string => $useType->value, $useTypes));
    }

    /**
     * @param list<string> $useTypes
     *
     * @return list<AddressUseType>
     */
    public static function toUseTypes(array $useTypes): array
    {
        return array_map(AddressUseType::from(...), $useTypes);
    }

    /** @return array<string, string> EMAIL: {email}; GEO: {name, street, building, flat, city, zip, country}; GLN: {gln} */
    public static function addressDetails(AddressDetails $details): array
    {
        return match (true) {
            $details instanceof EmailAddressDetails => ['email' => $details->email],
            $details instanceof GeoAddressDetails => [
                'name' => $details->name,
                'street' => $details->street,
                'building' => $details->building,
                'flat' => $details->flat,
                'city' => $details->city,
                'zip' => (string) $details->zip,
                'country' => $details->country,
            ],
            $details instanceof GLNAddressDetails => ['gln' => (string) $details->gln],
            default => throw new \InvalidArgumentException('Unknown address details: ' . $details::class),
        };
    }

    /**
     * What the details of an address read as once the person's personal data is erased: valid values that identify
     * nobody. The erased address itself was removed by the erasure.
     *
     * @return array<string, string>
     */
    public static function erasedAddressDetails(AddressType $type): array
    {
        return match ($type) {
            AddressType::EMAIL => ['email' => 'erased@erased.invalid'],
            AddressType::GEO => ['name' => '', 'street' => '', 'building' => '', 'flat' => '', 'city' => '', 'zip' => '', 'country' => ''],
            AddressType::GLN => ['gln' => '0000000000000'],
        };
    }

    /** @param array<string, string> $details */
    public static function toEmailAddressDetails(array $details): EmailAddressDetails
    {
        return EmailAddressDetails::of($details['email']);
    }

    /** @param array<string, string> $details */
    public static function toGeoAddressDetails(array $details): GeoAddressDetails
    {
        return new GeoAddressDetails(
            $details['name'],
            $details['street'],
            $details['building'],
            $details['flat'],
            $details['city'],
            ZipCode::of($details['zip']),
            $details['country'],
        );
    }

    /** @param array<string, string> $details */
    public static function toGLNAddressDetails(array $details): GLNAddressDetails
    {
        return GLNAddressDetails::of(new GlobalLocationNumber($details['gln']));
    }
}
