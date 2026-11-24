<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Infrastructure\Converter;

use Ecotone\Messaging\Attribute\MediaTypeConverter;
use Ecotone\Messaging\Conversion\Converter;
use Ecotone\Messaging\Conversion\MediaType;
use Ecotone\Messaging\Handler\Type;

/**
 * Converts JSON payloads to PHP arrays and back.
 *
 * Consumers of public events receive the payload as an array and map it in their own ACL, so they never depend on the
 * publisher's classes (see docs/knowledge-base/engineering/public-events.md).
 */
#[MediaTypeConverter]
final class JsonArrayConverter implements Converter
{
    public function convert($source, Type $sourceType, MediaType $sourceMediaType, Type $targetType, MediaType $targetMediaType)
    {
        if ($sourceMediaType->isCompatibleWith(MediaType::createApplicationJson())) {
            return json_decode((string) $source, true, flags: \JSON_THROW_ON_ERROR);
        }

        return json_encode($source, \JSON_THROW_ON_ERROR);
    }

    public function matches(Type $sourceType, MediaType $sourceMediaType, Type $targetType, MediaType $targetMediaType): bool
    {
        $json = MediaType::createApplicationJson();
        $php = MediaType::createApplicationXPHP();

        return ($sourceMediaType->isCompatibleWith($json) && $targetMediaType->isCompatibleWith($php) && $targetType->isArrayButNotClassBasedCollection())
            || ($sourceMediaType->isCompatibleWith($php) && $sourceType->isArrayButNotClassBasedCollection() && $targetMediaType->isCompatibleWith($json));
    }
}
