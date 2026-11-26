<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\PublishedLanguage;

use ByDomain\ArchIM\Messaging\Contract\JsonSchemaContract;
use ByDomain\ArchIM\Messaging\PublicEvent as PublicEventContract;
use ByDomain\ArchIM\Messaging\PublicEventPayload;
use ByDomain\ArchIM\Product\Fixtures\CatalogStandIn;
use ByDomain\ArchIM\Product\Fixtures\Definitions;
use ByDomain\ArchIM\Product\Infrastructure\Converter\DefinitionShape;
use ByDomain\ArchIM\Product\ProductTestSupport;
use ByDomain\ArchIM\Product\PublishedLanguage\Command\DefineDraft;
use ByDomain\ArchIM\Product\PublishedLanguage\Command\PublishVersion;
use ByDomain\ArchIM\Product\PublishedLanguage\Command\WithdrawDefinition;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The JSON contracts of Product's public events, from both sides: what Product publishes matches its schemas, every
 * example is accepted and reads back as a definition, and a consumer in another deployment follows definitions from the
 * examples and from what Product publishes.
 */
final class ContractTest extends TestCase
{
    public const string PUBLIC_EVENTS = __DIR__ . '/../../src/PublishedLanguage/PublicEvent/schema/';

    private const string DEFINITIONS = 'product.definitions.json';

    /** @return iterable<string, array{string}> */
    public static function schema_provider(): iterable
    {
        foreach (glob(self::PUBLIC_EVENTS . 'public.*.json') ?: [] as $file) {
            yield basename($file) => [$file];
        }
    }

    #[Test]
    #[DataProvider('schema_provider')]
    public function every_example_of_a_schema_matches_it(string $schemaFile): void
    {
        foreach (JsonSchemaContract::examples($schemaFile) as $example) {
            JsonSchemaContract::assertMatches($schemaFile, $example);
        }
    }

    #[Test]
    public function every_public_event_has_a_schema_named_after_it_and_no_schema_is_left_over(): void
    {
        $names = [];
        foreach (glob(__DIR__ . '/../../src/PublishedLanguage/PublicEvent/*.php') ?: [] as $file) {
            /** @var class-string<PublicEventContract> $class */
            $class = __NAMESPACE__ . '\\PublicEvent\\' . basename($file, '.php');
            $names[] = $class::publicName() . '.json';
        }
        $schemas = array_map(basename(...), glob(self::PUBLIC_EVENTS . 'public.*.json') ?: []);
        sort($names);
        sort($schemas);

        self::assertSame($schemas, $names);
    }

    #[Test]
    #[DataProvider('schema_provider')]
    public function a_published_definition_in_an_example_reads_back_whole(string $schemaFile): void
    {
        foreach (JsonSchemaContract::examples($schemaFile) as $example) {
            if (isset($example['definition'])) {
                self::assertEquals($example['definition'], self::asTransmitted(json_encode(DefinitionShape::of(DefinitionShape::toDefinition($example['definition'])), \JSON_THROW_ON_ERROR)));
            }
        }
        $this->addToAssertionCount(1);
    }

    #[Test]
    public function the_public_events_product_publishes_match_their_schemas_and_a_consumer_follows_them(): void
    {
        $ecotone = ProductTestSupport::bootstrap();
        $definitions = ProductTestSupport::definitions($ecotone);
        $pen = Definitions::pen();
        $bundle = Definitions::laptopBundle();
        foreach ([$pen, $bundle] as $definition) {
            $definitions->defineDraft(new DefineDraft($definition, new \DateTimeImmutable('2026-11-02T09:00:00+00:00')));
            $definitions->publishVersion(new PublishVersion($definition->id(), new \DateTimeImmutable('2026-12-01T00:00:00+00:00'), new \DateTimeImmutable('2026-11-03T09:00:00+00:00')));
        }
        $definitions->defineDraft(new DefineDraft(Definitions::pen($pen->id(), 'Pen P-100 Pro'), new \DateTimeImmutable('2026-11-04T09:00:00+00:00')));
        $definitions->publishVersion(new PublishVersion($pen->id(), new \DateTimeImmutable('2027-03-01T00:00:00+00:00'), new \DateTimeImmutable('2026-11-04T09:00:00+00:00')));
        $definitions->withdraw(new WithdrawDefinition($bundle->id(), new \DateTimeImmutable('2027-01-01T00:00:00+00:00'), new \DateTimeImmutable('2026-11-05T09:00:00+00:00')));
        $catalog = new CatalogStandIn();

        foreach (array_filter($ecotone->getRecordedEvents(), static fn(object $event): bool => $event instanceof PublicEventContract) as $event) {
            $payload = self::asTransmitted(PublicEventPayload::toJson($event));
            JsonSchemaContract::assertMatches(self::PUBLIC_EVENTS . $event::publicName() . '.json', $payload);
            $catalog->receive($event::publicName(), $payload);
        }

        self::assertSame('Pen P-100', $catalog->nameAt((string) $pen->id(), new \DateTimeImmutable('2027-02-28T23:59:59+00:00')));
        self::assertSame('Pen P-100 Pro', $catalog->nameAt((string) $pen->id(), new \DateTimeImmutable('2027-03-01T00:00:00+00:00')));
        self::assertSame(['colour', 'length', 'tip', 'code', 'launch', 'engraving'], $catalog->versions[(string) $pen->id()][0]['features']);
        self::assertSame('Laptop bundle', $catalog->nameAt((string) $bundle->id(), new \DateTimeImmutable('2026-12-31T00:00:00+00:00')));
        self::assertNull($catalog->nameAt((string) $bundle->id(), new \DateTimeImmutable('2027-01-01T00:00:00+00:00')));
    }

    #[Test]
    #[DataProvider('schema_provider')]
    public function a_consumer_in_another_deployment_reads_every_example(string $schemaFile): void
    {
        $catalog = new CatalogStandIn();

        foreach (JsonSchemaContract::examples($schemaFile) as $example) {
            $catalog->receive(basename($schemaFile, '.json'), $example);
        }

        self::assertNotSame([], [...$catalog->versions, ...$catalog->withdrawnFrom]);
    }

    #[Test]
    public function schemas_reject_what_a_consumer_could_not_read(): void
    {
        $schema = self::PUBLIC_EVENTS . 'public.product.product_type_version_published.json';
        $example = JsonSchemaContract::examples($schema)[0];

        $withoutFeatures = $example;
        unset($withoutFeatures['definition']['features']);
        JsonSchemaContract::assertRejects($schema, $withoutFeatures);
        JsonSchemaContract::assertRejects($schema, ['definition' => ['kind' => 'PACKAGE_TYPE']] + $example);
        $badConstraint = $example;
        $badConstraint['definition']['features'][0]['constraint'] = ['type' => 'NUMERIC_RANGE', 'min' => '1'];
        JsonSchemaContract::assertRejects($schema, $badConstraint);
        $badRule = JsonSchemaContract::examples(self::PUBLIC_EVENTS . 'public.product.package_type_version_published.json')[0];
        $badRule['definition']['selectionRules'][0] = ['type' => 'isSubsetOf', 'set' => 'bags', 'min' => -1, 'max' => null];
        JsonSchemaContract::assertRejects(self::PUBLIC_EVENTS . 'public.product.package_type_version_published.json', $badRule);
        self::assertFileExists(self::PUBLIC_EVENTS . self::DEFINITIONS);
    }

    /** @return array<string, mixed> */
    private static function asTransmitted(string $json): array
    {
        return json_decode($json, true, flags: \JSON_THROW_ON_ERROR);
    }
}
