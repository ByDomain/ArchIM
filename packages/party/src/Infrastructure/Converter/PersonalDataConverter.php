<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Infrastructure\Converter;

use ByDomain\ArchIM\Party\Person\PersonalData;
use Ecotone\Messaging\Attribute\Converter;

final class PersonalDataConverter
{
    #[Converter]
    public function convertTo(array $value): PersonalData
    {
        return PersonalData::from($value['firstName'] ?? '', $value['lastName'] ?? '');
    }

    #[Converter]
    public function convertFrom(PersonalData $data): array
    {
        return ['firstName' => $data->firstName, 'lastName' => $data->lastName];
    }
}
