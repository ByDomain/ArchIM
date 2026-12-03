<?php

declare(strict_types=1);

namespace ArchIM\Infrastructure\Converter;

use ArchIM\Validity;
use Ecotone\Messaging\Attribute\Converter;

final class ValidityConverter
{
    #[Converter]
    public function convertTo(array $value): Validity
    {
        return Validity::fromArray($value);
    }

    #[Converter]
    public function convertFrom(Validity $validity): array
    {
        return $validity->toArray();
    }
}
