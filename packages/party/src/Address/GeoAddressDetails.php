<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Address;

use ByDomain\ArchIM\ZipCode;

final readonly class GeoAddressDetails implements AddressDetails
{
    public function __construct(
        public string $name,
        public string $street,
        public string $building,
        public string $flat,
        public string $city,
        public ZipCode $zip,
        public string $country,
    ) {}

    public function __toString(): string
    {
        return json_encode([
            'name' => $this->name,
            'street' => $this->street,
            'building' => $this->building,
            'flat' => $this->flat,
            'city' => $this->city,
            'zip' => (string) $this->zip,
            'country' => $this->country,
        ], JSON_THROW_ON_ERROR);
    }

    public static function from(
        string $name,
        string $street,
        string $building,
        string $flat,
        string $city,
        ZipCode $zip,
        string $country,
    ): self {
        return new self($name, $street, $building, $flat, $city, $zip, $country);
    }

    public function equals(AddressDetails $other): bool
    {
        if (!$other instanceof self) {
            return false;
        }

        return $this->name === $other->name
            && $this->street === $other->street
            && $this->building === $other->building
            && $this->flat === $other->flat
            && $this->city === $other->city
            && $this->zip->equals($other->zip)
            && $this->country === $other->country;
    }
}
