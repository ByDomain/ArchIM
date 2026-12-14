<?php

declare(strict_types=1);

namespace ArchIM\CatalogSymfonyBundle\Http;

use ArchIM\Catalog\Category\Category;
use ArchIM\Catalog\Category\CategoryId;
use ArchIM\Catalog\Category\CategoryRef;
use ArchIM\Catalog\Entry\Channel;
use ArchIM\Catalog\Entry\EntryContent;
use ArchIM\Catalog\Entry\EntryText;
use ArchIM\Catalog\Entry\Locale;
use ArchIM\Catalog\PublishedLanguage\ProductId;
use ArchIM\Catalog\ReadModel\CatalogEntryRecord;
use ArchIM\Catalog\ReadModel\CategoryRecord;
use ArchIM\Catalog\ReadModel\CategoryTreeRecord;
use ArchIM\Catalog\ReadModel\CompletenessRecord;
use ArchIM\Catalog\ReadModel\FeatureFilter;
use ArchIM\Catalog\ReadModel\OfferRecord;
use ArchIM\Catalog\ReadModel\ProductParty;
use ArchIM\Catalog\ReadModel\RelatedOffer;
use ArchIM\Catalog\ReadModel\SearchOffer;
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
        return ['offer' => array_map(self::offered(...), $offer)];
    }

    /**
     * @param list<RelatedOffer> $related
     *
     * @return array{relatedOffers: list<array<string, mixed>>}
     */
    public static function relatedOffers(array $related): array
    {
        return ['relatedOffers' => array_map(static fn(RelatedOffer $offer): array => [
            'type' => $offer->type,
            'direction' => $offer->direction,
            ...self::offered($offer->offer),
        ], $related)];
    }

    /**
     * @param list<ProductParty> $parties
     *
     * @return array{parties: list<array{role: string, party: string, name: ?string}>}
     */
    public static function parties(array $parties): array
    {
        return ['parties' => array_map(static fn(ProductParty $party): array => ['role' => $party->role, 'party' => $party->party, 'name' => $party->name], $parties)];
    }

    /** @return array{entryId: string, channel: string, complete: bool, gaps: list<string>} */
    public static function completeness(CompletenessRecord $completeness, Channel $channel): array
    {
        return ['entryId' => (string) $completeness->entryId, 'channel' => (string) $channel, 'complete' => $completeness->isComplete(), 'gaps' => $completeness->gaps];
    }

    /**
     * @param list<CompletenessRecord> $incomplete
     *
     * @return array{channel: string, entries: list<array{entryId: string, channel: string, complete: bool, gaps: list<string>}>}
     */
    public static function incompleteEntries(array $incomplete, Channel $channel): array
    {
        return ['channel' => (string) $channel, 'entries' => array_map(static fn(CompletenessRecord $entry): array => self::completeness($entry, $channel), $incomplete)];
    }

    /** @return array{channel: string, version: int, categories: list<array<string, mixed>>} */
    public static function categoryTree(Channel $channel, CategoryTreeRecord $tree): array
    {
        return ['channel' => (string) $channel, 'version' => $tree->version, 'categories' => array_map(static fn(Category $category): array => [
            'id' => (string) $category->id,
            'parent' => $category->parent === null ? null : (string) $category->parent,
            'names' => array_map(static fn(string $locale, string $name): array => ['locale' => $locale, 'name' => $name], array_keys($category->names), array_values($category->names)),
            ...self::validity($category->validity),
        ], $tree->categories)];
    }

    /**
     * The categories of a channel's tree sent in a body, replacing the whole tree.
     *
     * @return list<Category>
     */
    public static function categoriesOf(JsonBody $body): array
    {
        return array_map(static function (JsonBody $category): Category {
            $id = self::category($category->string('id'));
            $names = [];
            foreach ($category->requiredObjects('names') as $name) {
                $locale = (string) self::locale($name->string('locale'));
                if (\array_key_exists($locale, $names)) {
                    throw new \InvalidArgumentException(\sprintf('Category %s is named in %s twice; a category has one name per locale', $id, $locale));
                }
                $names[$locale] = $name->string('name');
            }
            $parent = $category->optionalString('parent');

            return new Category($id, $parent === null ? null : self::category($parent), $names, Validity::between($category->optionalMoment('validFrom'), $category->optionalMoment('validTo')));
        }, $body->requiredObjects('categories'));
    }

    /**
     * @param list<CategoryRecord> $categories
     *
     * @return array{categories: list<array{id: string, parent: ?string, name: ?string}>}
     */
    public static function categories(array $categories): array
    {
        return ['categories' => array_map(static fn(CategoryRecord $category): array => [
            'id' => (string) $category->id,
            'parent' => $category->parent === null ? null : (string) $category->parent,
            'name' => $category->name,
        ], $categories)];
    }

    /** A search of a channel's offer sent in a body, at `validAt` or at `$now`. */
    public static function searchOf(JsonBody $body, \DateTimeImmutable $now): SearchOffer
    {
        $metadata = [];
        foreach ($body->objects('metadata') as $index => $item) {
            $key = $item->string('key');
            if (preg_match(EntryContent::METADATA_KEY_PATTERN, $key) !== 1) {
                throw new MalformedRequest(\sprintf('metadata[%d].key is a lower-case letter, then at most 63 lower-case letters, digits, _, . and -, not %s', $index, $key));
            }
            if (\array_key_exists($key, $metadata)) {
                throw new MalformedRequest(\sprintf('Metadata key %s is given twice; a search filters by one value per key', $key));
            }
            $metadata[$key] = $item->string('value');
        }
        $category = $body->optionalString('category');

        return new SearchOffer(
            self::channel($body->string('channel')),
            self::locale($body->string('locale')),
            $body->optionalMoment('validAt') ?? $now,
            $body->optionalString('text'),
            $category === null ? null : self::category($category),
            array_map(static fn(JsonBody $feature): FeatureFilter => self::read(static fn(): FeatureFilter => new FeatureFilter($feature->string('name'), $feature->optionalString('value'))), $body->objects('features')),
            $metadata,
        );
    }

    public static function category(string $id): CategoryId
    {
        return self::read(static fn(): CategoryId => CategoryId::of($id));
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
            ...self::validity($content->validity),
            'metadata' => self::metadata($content->metadata),
            'categories' => array_map(static fn(CategoryRef $place): array => ['channel' => (string) $place->channel, 'category' => (string) $place->category], $content->categories),
        ];
    }

    /** @return array<string, mixed> */
    private static function offered(OfferRecord $offered): array
    {
        return [
            'entryId' => (string) $offered->entryId,
            'product' => (string) $offered->product,
            'name' => $offered->name,
            'description' => $offered->description,
            'metadata' => self::metadata($offered->metadata),
            'productVersion' => $offered->productVersion,
            'productName' => $offered->productName,
        ];
    }

    /** @return array{validFrom: ?string, validTo: ?string} open ends as null */
    private static function validity(Validity $validity): array
    {
        return [
            'validFrom' => $validity->validFrom == Validity::always()->validFrom ? null : HttpApi::moment($validity->validFrom),
            'validTo' => $validity->validTo == Validity::always()->validTo ? null : HttpApi::moment($validity->validTo),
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
