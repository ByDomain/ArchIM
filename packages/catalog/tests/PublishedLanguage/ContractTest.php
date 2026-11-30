<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Catalog\PublishedLanguage;

use ByDomain\ArchIM\Catalog\CatalogTestSupport;
use ByDomain\ArchIM\Catalog\Entry\WithdrawalReason;
use ByDomain\ArchIM\Catalog\Fixtures\Entries;
use ByDomain\ArchIM\Catalog\Fixtures\InMemoryOfferableProducts;
use ByDomain\ArchIM\Catalog\Fixtures\SyndicationStandIn;
use ByDomain\ArchIM\Catalog\PublishedLanguage\Command\CreateCatalogEntry;
use ByDomain\ArchIM\Catalog\PublishedLanguage\Command\PublishCatalogEntry;
use ByDomain\ArchIM\Catalog\PublishedLanguage\Command\ReviseCatalogEntry;
use ByDomain\ArchIM\Catalog\PublishedLanguage\Command\WithdrawCatalogEntry;
use ByDomain\ArchIM\Messaging\Contract\JsonSchemaContract;
use ByDomain\ArchIM\Messaging\PublicEvent as PublicEventContract;
use ByDomain\ArchIM\Messaging\PublicEventPayload;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The JSON contracts of Catalog's public events, from both sides: what Catalog publishes matches its schemas, every
 * example is accepted, and a consumer in another deployment follows the offer from the examples and from what Catalog
 * publishes.
 */
final class ContractTest extends TestCase
{
    public const string PUBLIC_EVENTS = __DIR__ . '/../../src/PublishedLanguage/PublicEvent/schema/';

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

        self::assertEqualsCanonicalizing(array_map(basename(...), glob(self::PUBLIC_EVENTS . 'public.*.json') ?: []), $names);
        self::assertFileExists(self::PUBLIC_EVENTS . 'catalog.definitions.json');
    }

    /** A new public event is re-publishable to a consumer deployed later (ADR 0010) unless it starts work elsewhere. */
    #[Test]
    public function every_public_event_with_a_schema_can_be_re_published(): void
    {
        $schemas = array_map(static fn(string $file): string => basename($file, '.json'), glob(self::PUBLIC_EVENTS . 'public.*.json') ?: []);

        self::assertEqualsCanonicalizing($schemas, RepublishablePublicEvents::PUBLIC_EVENTS);
    }

    #[Test]
    public function the_public_events_catalog_publishes_match_their_schemas_and_a_consumer_follows_them(): void
    {
        $products = new InMemoryOfferableProducts();
        $products->publish($pen = ProductId::of('pen-p100'), new \DateTimeImmutable('2026-12-01T00:00:00+00:00'));
        $products->publish($bundle = ProductId::of('0b9e6a52-3c1d-4e8f-a7b6-5d4c3b2a1f0e'), new \DateTimeImmutable('2026-12-01T00:00:00+00:00'));
        $ecotone = CatalogTestSupport::bootstrap($products);
        $entries = CatalogTestSupport::entries($ecotone);
        $at = new \DateTimeImmutable('2026-11-20T09:00:00+00:00');
        $penEntry = CatalogEntryId::random();
        $bundleEntry = CatalogEntryId::random();
        $entries->create(new CreateCatalogEntry($penEntry, $pen, Entries::pen(), $at));
        $entries->create(new CreateCatalogEntry($bundleEntry, $bundle, Entries::pen(name: 'Zestaw laptopowy', channels: ['marketplace-x']), $at));
        $entries->publish(new PublishCatalogEntry($penEntry, $at));
        $entries->publish(new PublishCatalogEntry($bundleEntry, $at));
        $entries->revise(new ReviseCatalogEntry($penEntry, Entries::pen(name: 'Długopis P-100 Pro', channels: ['web']), $at));
        $entries->withdraw(new WithdrawCatalogEntry($bundleEntry, new \DateTimeImmutable('2027-01-01T00:00:00+00:00'), WithdrawalReason::PRODUCT_WITHDRAWN, $at));
        $syndication = new SyndicationStandIn();

        $published = array_filter($ecotone->getRecordedEvents(), static fn(object $event): bool => $event instanceof PublicEventContract);
        foreach (array_reverse($published) as $event) {
            $payload = json_decode(PublicEventPayload::toJson($event), true, flags: \JSON_THROW_ON_ERROR);
            JsonSchemaContract::assertMatches(self::PUBLIC_EVENTS . $event::publicName() . '.json', $payload);
            $syndication->receive($event::publicName(), $payload);
        }

        self::assertCount(4, $published);
        self::assertSame([(string) $penEntry => 'Długopis P-100 Pro'], $syndication->offeredIn('web', 'pl-PL'), 'delivered in reverse, followed by version');
        self::assertSame([], $syndication->offeredIn('shop', 'pl-PL'), 'no longer in the shop');
        self::assertSame([], $syndication->offeredIn('marketplace-x', 'pl-PL'), 'withdrawn');
    }

    #[Test]
    #[DataProvider('schema_provider')]
    public function a_consumer_in_another_deployment_reads_every_example(string $schemaFile): void
    {
        $syndication = new SyndicationStandIn();

        foreach (JsonSchemaContract::examples($schemaFile) as $example) {
            $syndication->receive(basename($schemaFile, '.json'), $example);
        }

        self::assertNotSame([], $syndication->entries);
    }

    #[Test]
    public function schemas_reject_what_a_consumer_could_not_read(): void
    {
        $published = self::PUBLIC_EVENTS . 'public.catalog.catalog_entry_published.json';
        $example = JsonSchemaContract::examples($published)[0];

        JsonSchemaContract::assertRejects($published, ['channels' => []] + $example);
        JsonSchemaContract::assertRejects($published, ['channels' => ['Web']] + $example);
        JsonSchemaContract::assertRejects($published, ['texts' => [['locale' => 'polish', 'name' => 'Długopis', 'description' => '']]] + $example);
        JsonSchemaContract::assertRejects($published, ['texts' => [['locale' => 'pl-PL', 'name' => '', 'description' => '']]] + $example);
        $withdrawn = self::PUBLIC_EVENTS . 'public.catalog.catalog_entry_withdrawn.json';
        JsonSchemaContract::assertRejects($withdrawn, ['reason' => 'expired'] + JsonSchemaContract::examples($withdrawn)[0]);
    }
}
