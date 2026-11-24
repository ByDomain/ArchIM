<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Infrastructure\Converter;

use ByDomain\ArchIM\Party\Organization\OrganizationName;
use ByDomain\ArchIM\Party\Organization\OrganizationNameUse;
use ByDomain\ArchIM\Validity;
use Ecotone\Messaging\Attribute\Converter;

final class OrganizationNameConverter
{
    #[Converter]
    public function convertTo(array $value): OrganizationName
    {
        return new OrganizationName(
            value: $value['value'],
            use: OrganizationNameUse::from($value['use']),
            validity: new Validity(
                new \DateTimeImmutable()->setTimestamp($value['validity']['validFrom']),
                new \DateTimeImmutable()->setTimestamp($value['validity']['validTo']),
            ),
        );
    }

    #[Converter]
    public function convertFrom(OrganizationName $name): array
    {
        return [
            'value' => $name->value,
            'use' => $name->use->value,
            'validity' => [
                'validFrom' => $name->validity->validFrom->getTimestamp(),
                'validTo' => $name->validity->validTo->getTimestamp(),
            ],
        ];
    }
}
