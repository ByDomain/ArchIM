<?php

declare(strict_types=1);

namespace ArchIM\CatalogSymfonyBundle\Http;

use ArchIM\Catalog\Entry\EntryContent;
use ArchIM\Contract\Catalog\CatalogContract;
use cebe\openapi\Reader;
use cebe\openapi\spec\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The OpenAPI definition speaks of the content of entries as Catalog's public events do (`catalog.definitions.json`),
 * so that the two never tell a client different things.
 */
final class CatalogApiDefinitionTest extends TestCase
{
    /** @return iterable<string, array{string, string}> a schema of the API and the definition of the events it repeats */
    public static function values(): iterable
    {
        yield 'channel' => ['Channel', 'channel'];
        yield 'category' => ['CategoryId', 'categoryId'];
        yield 'product' => ['Product', 'product'];
    }

    #[Test]
    #[DataProvider('values')]
    public function a_value_is_read_as_the_public_events_carry_it(string $schema, string $definition): void
    {
        $api = self::schema($schema);
        $events = self::definitions()[$definition];

        self::assertSame([$events['pattern'] ?? null, $events['maxLength'], $events['minLength'] ?? null], [$api->pattern, $api->maxLength, $api->minLength]);
    }

    #[Test]
    public function a_text_is_read_as_the_public_events_carry_it(): void
    {
        $text = self::definitions()['text']['properties'];

        self::assertSame($text['locale']['pattern'], self::schema('Locale')->pattern);
        self::assertSame([$text['name']['minLength'], $text['name']['maxLength']], [self::property('Text', 'name')->minLength, self::property('Text', 'name')->maxLength]);
    }

    /** The key's form is the module's own, which the API refuses as malformed before the module sees it. */
    #[Test]
    public function a_metadata_key_is_read_as_the_public_events_carry_it_and_the_module_checks_it(): void
    {
        $key = self::schema('Metadata')->items;
        self::assertInstanceOf(Schema::class, $key);
        $pattern = $key->properties['key']->pattern ?? null;

        self::assertSame(self::definitions()['metadata']['items']['properties']['key']['pattern'], $pattern);
        self::assertSame('/' . $pattern . '/', EntryContent::METADATA_KEY_PATTERN);
    }

    /** A category tree is sent and answered in the shape `category_tree_changed` publishes it in. */
    #[Test]
    public function a_category_is_read_as_the_public_events_carry_it(): void
    {
        $event = json_decode((string) file_get_contents(CatalogContract::PUBLIC_EVENTS . 'public.catalog.category_tree_changed.json'), true, flags: \JSON_THROW_ON_ERROR);
        $category = $event['properties']['categories']['items'];
        $name = $category['properties']['names']['items']['properties'];

        // the tree answers every field; a revision may leave out a category's parent and validity
        $answered = [...self::schema('Category')->required, 'parent', 'validFrom', 'validTo'];
        sort($answered);
        $published = $category['required'];
        sort($published);
        self::assertSame($published, $answered);
        self::assertSame($category['properties']['names']['minItems'], self::property('Category', 'names')->minItems);
        self::assertSame($name['locale']['pattern'], self::schema('Locale')->pattern);
        self::assertSame([$name['name']['minLength'], $name['name']['maxLength']], [self::property('CategoryName', 'name')->minLength, self::property('CategoryName', 'name')->maxLength]);
    }

    private static function property(string $schema, string $property): Schema
    {
        $found = self::schema($schema)->properties[$property] ?? null;
        self::assertInstanceOf(Schema::class, $found);

        return $found;
    }

    private static function schema(string $name): Schema
    {
        $schema = Reader::readFromYamlFile(CatalogContract::OPENAPI)->components?->schemas[$name] ?? null;
        self::assertInstanceOf(Schema::class, $schema);

        return $schema;
    }

    /** @return array<string, array<string, mixed>> */
    private static function definitions(): array
    {
        return json_decode((string) file_get_contents(CatalogContract::PUBLIC_EVENTS . 'catalog.definitions.json'), true, flags: \JSON_THROW_ON_ERROR)['$defs'];
    }
}
