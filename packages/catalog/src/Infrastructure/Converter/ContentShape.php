<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Catalog\Infrastructure\Converter;

use ByDomain\ArchIM\Catalog\Entry\Channel;
use ByDomain\ArchIM\Catalog\Entry\EntryContent;
use ByDomain\ArchIM\Catalog\Entry\EntryText;
use ByDomain\ArchIM\Catalog\Entry\Locale;

/**
 * The content of an entry as stored and as published (event-carried state): texts and metadata as lists, so that an
 * empty one is still a JSON array. Changing it needs an upcaster for the events already stored (module-conventions.md)
 * and a new version of the public events.
 *
 * @internal
 */
final class ContentShape
{
    /** @return array{texts: list<array{locale: string, name: string, description: string}>, channels: list<string>, validFrom: ?string, validTo: ?string, metadata: list<array{key: string, value: string}>} */
    public static function of(EntryContent $content): array
    {
        return [
            'texts' => self::texts($content),
            'channels' => self::channels($content),
            ...StoredValues::validity($content->validity),
            'metadata' => self::metadata($content),
        ];
    }

    /** @param array{texts: list<array{locale: string, name: string, description: string}>, channels: list<string>, validFrom: ?string, validTo: ?string, metadata: list<array{key: string, value: string}>} $content */
    public static function toContent(array $content): EntryContent
    {
        return new EntryContent(
            array_map(static fn(array $text): EntryText => new EntryText(Locale::of($text['locale']), $text['name'], $text['description']), $content['texts']),
            array_map(Channel::of(...), $content['channels']),
            StoredValues::toValidity(['validFrom' => $content['validFrom'], 'validTo' => $content['validTo']]),
            array_column($content['metadata'], 'value', 'key'),
        );
    }

    /** @return list<array{locale: string, name: string, description: string}> */
    public static function texts(EntryContent $content): array
    {
        return array_map(static fn(EntryText $text): array => ['locale' => (string) $text->locale, 'name' => $text->name, 'description' => $text->description], $content->texts);
    }

    /** @return list<string> */
    public static function channels(EntryContent $content): array
    {
        return array_map(strval(...), $content->channels);
    }

    /** @return list<array{key: string, value: string}> */
    public static function metadata(EntryContent $content): array
    {
        return array_map(static fn(string $key, string $value): array => ['key' => $key, 'value' => $value], array_keys($content->metadata), array_values($content->metadata));
    }
}
