<?php

declare(strict_types=1);

namespace ArchIM\Party\Infrastructure\Converter;

use ArchIM\Party\PublishedLanguage\CapabilityId;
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
