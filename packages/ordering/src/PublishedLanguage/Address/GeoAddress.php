<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Ordering\PublishedLanguage\Address;

use Assert\Assertion;
use ByDomain\ArchIM\Ordering\PublishedLanguage\Address;

final readonly class GeoAddress implements Address
{
    final public const string TYPE = 'geo';

    private const int COUNTRY_CODE_LENGTH = 2;

    public function __construct(
        public string $name,
        public ?string $supplement,
        public string $street,
        public string $city,
        public string $zipCode,
        public string $countryCode,
    ) {}

    public function __toString(): string
    {
        return implode(', ', array_filter([
            $this->supplement,
            $this->street,
            trim($this->zipCode . ' ' . $this->city),
            $this->countryCode,
        ], static fn(?string $part): bool => $part !== null && trim($part) !== ''));
    }

    public static function of(
        string $name,
        ?string $supplement,
        string $street,
        string $city,
        string $zipCode,
        string $countryCode,
    ): self {
        $address = new self($name, $supplement, $street, $city, $zipCode, $countryCode);

        if ($address->isEmpty()) {
            return $address;
        }

        Assertion::notBlank($street, 'Geo address requires a street');
        Assertion::notBlank($city, 'Geo address requires a city');
        Assertion::notBlank($zipCode, 'Geo address requires a zip code');
        Assertion::length($countryCode, self::COUNTRY_CODE_LENGTH, 'Geo address country code must be 2 characters: ' . $countryCode);

        return $address;
    }

    public static function fromArray(array $address): self
    {
        return new self(
            $address['name'],
            $address['supplement'],
            $address['street'],
            $address['city'],
            $address['zipCode'],
            $address['countryCode'],
        );
    }

    public function type(): string
    {
        return self::TYPE;
    }

    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'supplement' => $this->supplement,
            'street' => $this->street,
            'city' => $this->city,
            'zipCode' => $this->zipCode,
            'countryCode' => $this->countryCode,
        ];
    }

    public function isEmpty(): bool
    {
        return (string) $this === '';
    }
}
