<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Crm\Infrastructure\Converter;

use ByDomain\ArchIM\Crm\PublishedLanguage\ConsentId;
use Ecotone\Messaging\Attribute\Converter;

/** The consent's aggregate identifier in the event store metadata (`_aggregate_id`). */
final class ConsentIdConverter
{
    #[Converter]
    public function convertTo(string|\Stringable $value): ConsentId
    {
        return ConsentId::ofString((string) $value);
    }

    #[Converter]
    public function convertFrom(ConsentId $id): string
    {
        return (string) $id;
    }
}
