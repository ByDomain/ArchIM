<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Crm\Infrastructure\Converter;

use ByDomain\ArchIM\Crm\PublishedLanguage\InteractionId;
use Ecotone\Messaging\Attribute\Converter;

/** The interaction's aggregate identifier in the event store metadata (`_aggregate_id`). */
final class InteractionIdConverter
{
    #[Converter]
    public function convertTo(string|\Stringable $value): InteractionId
    {
        return InteractionId::ofString((string) $value);
    }

    #[Converter]
    public function convertFrom(InteractionId $id): string
    {
        return (string) $id;
    }
}
