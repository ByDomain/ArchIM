<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Catalog\Infrastructure\Product;

use ByDomain\ArchIM\Messaging\Contract\JsonSchemaContract;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The consumer side of Product's definition events: Catalog reads every example of Product's schemas, as the payload
 * arrives from Product's deployment. Only the JSON files are shared, never Product's classes; a renamed or reshaped event
 * fails here.
 */
final class ProductEventsContractTest extends TestCase
{
    private const string PRODUCT_SCHEMAS = __DIR__ . '/../../../../product/src/PublishedLanguage/PublicEvent/schema/';

    /** @return iterable<string, array{string, string}> */
    public static function published_provider(): iterable
    {
        yield 'product type' => [PublishedProductVersion::PRODUCT_TYPE, 'product-type'];
        yield 'package type' => [PublishedProductVersion::PACKAGE_TYPE, 'package-type'];
    }

    #[Test]
    #[DataProvider('published_provider')]
    public function catalog_reads_every_example_of_a_published_version(string $publicName, string $kind): void
    {
        $schema = self::PRODUCT_SCHEMAS . $publicName . '.json';
        self::assertFileExists($schema, 'Catalog subscribes to a name Product publishes');

        foreach (JsonSchemaContract::examples($schema) as $example) {
            JsonSchemaContract::assertMatches($schema, $example);
            $version = PublishedProductVersion::fromPayload($publicName, $example);

            self::assertSame($example['id'], (string) $version->product);
            self::assertSame($kind, $version->kind);
            self::assertSame($example['version'], $version->version);
            self::assertSame($example['versionNumber'], $version->versionNumber);
            self::assertEquals(new \DateTimeImmutable($example['validFrom']), $version->validFrom);
            self::assertSame($example['definition']['name'], $version->name);
            self::assertSame($example['definition']['id']['value'], (string) $version->product, 'ProductId is the value of Product\'s {type, value} identifier');
        }
    }

    /** @return iterable<string, array{string, string}> */
    public static function withdrawn_provider(): iterable
    {
        yield 'product type' => [WithdrawnProduct::PRODUCT_TYPE, 'product-type'];
        yield 'package type' => [WithdrawnProduct::PACKAGE_TYPE, 'package-type'];
    }

    #[Test]
    #[DataProvider('withdrawn_provider')]
    public function catalog_reads_every_example_of_a_withdrawal(string $publicName, string $kind): void
    {
        $schema = self::PRODUCT_SCHEMAS . $publicName . '.json';
        self::assertFileExists($schema, 'Catalog subscribes to a name Product publishes');

        foreach (JsonSchemaContract::examples($schema) as $example) {
            JsonSchemaContract::assertMatches($schema, $example);
            $withdrawal = WithdrawnProduct::fromPayload($publicName, $example);

            self::assertSame($example['id'], (string) $withdrawal->product);
            self::assertSame($kind, $withdrawal->kind);
            self::assertSame($example['version'], $withdrawal->version);
            self::assertEquals(new \DateTimeImmutable($example['withdrawnFrom']), $withdrawal->withdrawnFrom);
        }
    }

    #[Test]
    public function moments_are_kept_in_utc(): void
    {
        $published = JsonSchemaContract::examples(self::PRODUCT_SCHEMAS . PublishedProductVersion::PRODUCT_TYPE . '.json')[0];
        $withdrawn = JsonSchemaContract::examples(self::PRODUCT_SCHEMAS . WithdrawnProduct::PRODUCT_TYPE . '.json')[0];

        self::assertSame('2026-11-30T22:00:00.000000+00:00', PublishedProductVersion::fromPayload(PublishedProductVersion::PRODUCT_TYPE, ['validFrom' => '2026-12-01T00:00:00.000000+02:00'] + $published)->validFrom->format('Y-m-d\TH:i:s.uP'));
        self::assertSame('2027-08-31T22:00:00.000000+00:00', WithdrawnProduct::fromPayload(WithdrawnProduct::PRODUCT_TYPE, ['withdrawnFrom' => '2027-09-01T00:00:00.000000+02:00'] + $withdrawn)->withdrawnFrom->format('Y-m-d\TH:i:s.uP'));
    }

    #[Test]
    public function an_event_of_another_kind_is_refused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        WithdrawnProduct::fromPayload('public.product.product_relationship_added', ['id' => 'pen-p100', 'version' => 2, 'withdrawnFrom' => '2027-09-01T00:00:00+00:00']);
    }
}
