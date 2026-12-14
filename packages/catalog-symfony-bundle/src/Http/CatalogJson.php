<?php

declare(strict_types=1);

namespace ArchIM\CatalogSymfonyBundle\Http;

use ArchIM\Catalog\Category\CategoryId;
use ArchIM\Catalog\Category\CategoryRef;
use ArchIM\Catalog\Entry\Channel;
use ArchIM\Catalog\Entry\EntryContent;
use ArchIM\Catalog\Entry\EntryText;
use ArchIM\Catalog\Entry\Locale;
use ArchIM\Catalog\PublishedLanguage\ProductId;
use ArchIM\Catalog\ReadModel\CatalogEntryRecord;
use ArchIM\Catalog\ReadModel\OfferRecord;
use ArchIM\RuntimeSymfonyBundle\Http\HttpApi;
use ArchIM\RuntimeSymfonyBundle\Http\JsonBody;
use ArchIM\RuntimeSymfonyBundle\Http\MalformedRequest;
use ArchIM\Validity;

/**
 * Entries as Catalog's HTTP API reads and answers them, their content in the shape Catalog publishes it in
 * (`catalog.definitions.json`): texts and metadata as lists, a validity whose open ends are null. A value whose form
 * the API defines (a channel, a locale, a category, a product) and is not met cannot be read: `400`; content breaking
 * a rule of an entry (a locale twice, an empty name) is refused by the module: `422`.
 */
final class CatalogJson
{
    /** @return array<string, mixed> */
    public static function entry(CatalogEntryRecord $entry): array
    {
        return [
            'entryId' => (string) $entry->entryId,
            'product' => (string) $entry->product,
            'status' => $entry->status,
            ...self::content($entry->content),
            'withdrawnFrom' => HttpApi::optionalMoment($entry->withdrawnFrom),
            'withdrawalReason' => $entry->withdrawalReason?->value,
        ];
    }

    /**
     * @param list<CatalogEntryRecord> $entries
     *
     * @return array{entries: list<array<string, mixed>>}
     */
    public static function entries(array $entries): array
    {
        return ['entries' => array_map(self::entry(...), $entries)];
    }

    /**
     * @param list<OfferRecord> $offer
     *
     * @return array{offer: list<array<string, mixed>>}
     */
    public static function offer(array $offer): array
    {
        return ['offer' => array_map(static fn(OfferRecord $offered): array => [
            'entryId' => (string) $offered->entryId,
            'product' => (string) $offered->product,
            'name' => $offered->name,
            'description' => $offered->description,
            'metadata' => self::metadata($offered->metadata),
            'productVersion' => $offered->productVersion,
            'productName' => $offered->productName,
        ], $offer)];
    }

    /** The content of an entry sent in a body, replacing the whole content it had. */
    public static function contentOf(JsonBody $body): EntryContent
    {
        $metadata = [];
        foreach ($body->objects('metadata') as $index => $item) {
            $key = $item->string('key');
            if (preg_match(EntryContent::METADATA_KEY_PATTERN, $key) !== 1) {
                throw new MalformedRequest(\sprintf('metadata[%d].key is a lower-case letter, then at most 63 lower-case letters, digits, _, . and -, not %s', $index, $key));
            }
            if (\array_key_exists($key, $metadata)) {
                throw new \InvalidArgumentException(\sprintf('Metadata key %s is given twice; an entry has one value per key', $key));
            }
            $metadata[$key] = $item->string('value');
        }

        return new EntryContent(
            array_map(static fn(JsonBody $text): EntryText => new EntryText(self::locale($text->string('locale')), $text->string('name'), $text->optionalString('description') ?? ''), $body->objects('texts')),
            array_map(self::channel(...), $body->strings('channels')),
            Validity::between($body->optionalMoment('validFrom'), $body->optionalMoment('validTo')),
            $metadata,
            array_map(static fn(JsonBody $place): CategoryRef => new CategoryRef(self::channel($place->string('channel')), self::read(static fn(): CategoryId => CategoryId::of($place->string('category')))), $body->objects('categories')),
        );
    }

    public static function product(string $productId): ProductId
    {
        return self::read(static fn(): ProductId => ProductId::of($productId));
    }

    public static function channel(string $name): Channel
    {
        return self::read(static fn(): Channel => Channel::of($name));
    }

    public static function locale(string $tag): Locale
    {
        return self::read(static fn(): Locale => Locale::of($tag));
    }

    /** @return array<string, mixed> */
    private static function content(EntryContent $content): array
    {
        return [
            'texts' => array_map(static fn(EntryText $text): array => ['locale' => (string) $text->locale, 'name' => $text->name, 'description' => $text->description], $content->texts),
            'channels' => array_map(strval(...), $content->channels),
            'validFrom' => $content->validity->validFrom == Validity::always()->validFrom ? null : HttpApi::moment($content->validity->validFrom),
            'validTo' => $content->validity->validTo == Validity::always()->validTo ? null : HttpApi::moment($content->validity->validTo),
            'metadata' => self::metadata($content->metadata),
            'categories' => array_map(static fn(CategoryRef $place): array => ['channel' => (string) $place->channel, 'category' => (string) $place->category], $content->categories),
        ];
    }

    /**
     * @param array<string, string> $metadata
     *
     * @return list<array{key: string, value: string}>
     */
    private static function metadata(array $metadata): array
    {
        return array_map(static fn(string $key, string $value): array => ['key' => $key, 'value' => $value], array_keys($metadata), array_values($metadata));
    }

    /**
     * A value of a form the API defines, read by the module's own type: a value out of that form is a malformed request.
     *
     * @template T
     *
     * @param \Closure(): T $read
     *
     * @return T
     */
    private static function read(\Closure $read): mixed
    {
        try {
            return $read();
        } catch (\InvalidArgumentException $malformed) {
            throw new MalformedRequest($malformed->getMessage(), $malformed);
        }
    }
}
