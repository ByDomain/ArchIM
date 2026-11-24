<?php

declare(strict_types=1);

namespace ByDomain\ArchIM;

use ByDomain\ArchIM\Infrastructure\Converter\JsonArrayConverter;
use ByDomain\ArchIM\Infrastructure\Converter\ValidityConverter;

class ConvertersFactory
{
    public static function build(): array
    {
        return [
            new ValidityConverter(),
            new JsonArrayConverter(),
        ];
    }

}
