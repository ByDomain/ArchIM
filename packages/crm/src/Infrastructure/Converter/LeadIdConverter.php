<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Crm\Infrastructure\Converter;

use ByDomain\ArchIM\Crm\PublishedLanguage\LeadId;
use Ecotone\Messaging\Attribute\Converter;

/** A lead's identifier as Ecotone carries it: a string, for example in Party's answer's `reply.target.leadId`. */
final class LeadIdConverter
{
    #[Converter]
    public function convertTo(string|\Stringable $value): LeadId
    {
        return LeadId::ofString((string) $value);
    }

    #[Converter]
    public function convertFrom(LeadId $id): string
    {
        return (string) $id;
    }
}
