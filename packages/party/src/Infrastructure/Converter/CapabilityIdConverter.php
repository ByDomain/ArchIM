<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Infrastructure\Converter;

use ByDomain\ArchIM\Party\PublishedLanguage\CapabilityId;
use Ecotone\Messaging\Attribute\Converter;

final class CapabilityIdConverter
{
    #[Converter]
    public function convertTo(string $value): CapabilityId
    {
        return CapabilityId::of($value);
    }

    #[Converter]
    public function convertFrom(CapabilityId $id): string
    {
        return (string) $id;
    }
}
