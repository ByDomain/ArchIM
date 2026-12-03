<?php

declare(strict_types=1);

namespace ArchIM\Ordering\PublishedLanguage\Address;

use ArchIM\Ordering\PublishedLanguage\Address;
use Assert\Assertion;

final class AddressFactory
{
    public static function create(array $address): Address
    {
        Assertion::keyExists($address, 'type');
        Assertion::keyExists($address, 'address');

        return match ($address['type']) {
            EmailAddress::TYPE => EmailAddress::fromArray($address['address']),
            GeoAddress::TYPE => GeoAddress::fromArray($address['address']),
            default => throw new \InvalidArgumentException('Unable to convert address type: ' . $address['type']),
        };
    }
}
