<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Infrastructure\Converter;

use ByDomain\ArchIM\Party\Address\GeoAddressDetails;
use ByDomain\ArchIM\ZipCode;
use Ecotone\Messaging\Attribute\Converter;

final class GeoAddressDetailsConverter
{
    /**
     * @param array{name: string, street: string, building: string, flat: string, city: string, zip: string, country: string} $value
     */
    #[Converter]
    public function convertTo(array $value): GeoAddressDetails
    {
        return new GeoAddressDetails(
            $value['name'],
            $value['street'],
            $value['building'],
            $value['flat'],
            $value['city'],
            ZipCode::of($value['zip']),
            $value['country'],
        );
    }

    /**
     * @return array{name: string, street: string, building: string, flat: string, city: string, zip: string, country: string}
     */
    #[Converter]
    public function convertFrom(GeoAddressDetails $details): array
    {
        return [
            'name' => $details->name,
            'street' => $details->street,
            'building' => $details->building,
            'flat' => $details->flat,
            'city' => $details->city,
            'zip' => (string) $details->zip,
            'country' => $details->country,
        ];
    }
}
