<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\Infrastructure;

use ByDomain\ArchIM\Contract\Party\PartyContract;
use ByDomain\ArchIM\Messaging\Contract\JsonSchemaContract;
use ByDomain\ArchIM\Messaging\MessageHeaders;
use ByDomain\ArchIM\Product\Fixtures\Definitions;
use ByDomain\ArchIM\Product\Infrastructure\Config\ProductConfig;
use ByDomain\ArchIM\Product\Infrastructure\Party\KnownParties;
use ByDomain\ArchIM\Product\Infrastructure\Party\RegisteredParty;
use ByDomain\ArchIM\Product\PartyLink\ProductPartyRole;
use ByDomain\ArchIM\Product\ProductIdentifier;
use ByDomain\ArchIM\Product\PublishedLanguage\Command\AddProductPartyLink;
use ByDomain\ArchIM\Product\PublishedLanguage\Command\AddProductRelationship;
use ByDomain\ArchIM\Product\PublishedLanguage\Command\DefineDraft;
use ByDomain\ArchIM\Product\PublishedLanguage\Command\InvalidateProductPartyLink;
use ByDomain\ArchIM\Product\PublishedLanguage\Command\PublishVersion;
use ByDomain\ArchIM\Product\PublishedLanguage\Exception\ProductPartyLinkNotAllowed;
use ByDomain\ArchIM\Product\PublishedLanguage\PartyId;
use ByDomain\ArchIM\Product\PublishedLanguage\ProductDefinitionGateway;
use ByDomain\ArchIM\Product\PublishedLanguage\ProductPartyLinkGateway;
use ByDomain\ArchIM\Product\PublishedLanguage\ProductPartyLinkId;
use ByDomain\ArchIM\Product\PublishedLanguage\ProductRelationshipGateway;
use ByDomain\ArchIM\Product\PublishedLanguage\ProductRelationshipId;
use ByDomain\ArchIM\Product\ReadModel\ComponentPartyRecord;
use ByDomain\ArchIM\Product\ReadModel\FindPartiesOfComponents;
use ByDomain\ArchIM\Product\ReadModel\FindPartiesOfProduct;
use ByDomain\ArchIM\Product\ReadModel\FindProductsOfParty;
use ByDomain\ArchIM\Product\ReadModel\ProductPartyLinkRecord;
use ByDomain\ArchIM\Product\ReadModel\ProductQueriesGateway;
use ByDomain\ArchIM\Product\Relationship\ProductRelationshipType;
use ByDomain\ArchIM\Quantity\Quantity;
use ByDomain\ArchIM\Quantity\Unit;
use ByDomain\ArchIM\Validity;
use Ecotone\Lite\Test\FlowTestSupport;
use Ecotone\Messaging\Endpoint\ExecutionPollingMetadata;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;

/**
 * Product–party links on real PostgreSQL: Party's registrations received on the `product.party_events` DBAL channel
 * into Product's record of known parties, the defining policies reading it, and the queries over the pen of the Product
 * card: who makes each component of the pen.
 *
 * Party's events are published here on the local bus with the payload already an array; the JSON decoding of a
 * Distributed Bus delivery (`JsonArrayConverter`) belongs to the runtime package. That the handlers are `#[Distributed]`
 * is checked by `ArchitectureTest`.
 */
#[Group('integration')]
final class ProductPartyLinkIntegrationTest extends TestCase
{
    private const string PARTY_SCHEMAS = PartyContract::PUBLIC_EVENTS;
    private const string AT = '2026-11-10T09:00:00+00:00';
    private const string PUBLISHED_FROM = '2026-12-01T00:00:00+00:00';
    private const string ASKED_AT = '2027-01-15T12:00:00+00:00';

    protected function setUp(): void
    {
        ProductDatabase::requireDatabase($this);
    }

    #[Test]
    public function a_party_registered_in_party_becomes_known_through_product_s_own_channel_once(): void
    {
        $ecotone = ProductDatabase::bootstrap();
        $this->drainPartyEvents($ecotone);
        $refill = self::published($ecotone);
        $party = PartyId::random();
        $add = new AddProductPartyLink(ProductPartyLinkId::random(), $refill, ProductPartyRole::manufacturer(), $party, self::date(self::AT));

        try {
            $ecotone->getGateway(ProductPartyLinkGateway::class)->add($add);
            self::fail('The party is not known before its registration arrives');
        } catch (ProductPartyLinkNotAllowed) {
        }
        $eventId = Uuid::uuid4()->toString();
        $this->receive($ecotone, RegisteredParty::ORGANIZATION_REGISTERED, $party, $eventId);
        $this->receive($ecotone, RegisteredParty::ORGANIZATION_REGISTERED, $redelivered = PartyId::random(), $eventId);
        self::assertSame(2, ProductDatabase::partyEventMessages(), 'waiting on Product\'s channel, not handled in the delivery');
        $this->drainPartyEvents($ecotone);
        $this->receive($ecotone, RegisteredParty::ORGANIZATION_REGISTERED, $party, Uuid::uuid4()->toString(), version: 5);
        $this->drainPartyEvents($ecotone);

        self::assertFalse(
            ProductDatabase::connection()->fetchOne('SELECT 1 FROM ' . KnownParties::TABLE . ' WHERE party_id = ?', [(string) $redelivered]),
            'a delivery repeating a public event id is dropped, whatever it carries',
        );
        self::assertSame(
            ['kind' => 'organization', 'version' => 1],
            ProductDatabase::connection()->fetchAssociative('SELECT kind, version FROM ' . KnownParties::TABLE . ' WHERE party_id = ?', [(string) $party]),
            'a repeated registration under a new event id changes nothing',
        );
        $ecotone->getGateway(ProductPartyLinkGateway::class)->add($add);
        self::assertSame([(string) $party], array_map(static fn(ProductPartyLinkRecord $link): string => (string) $link->party, $this->queries($ecotone)->partiesOf(new FindPartiesOfProduct($refill))));
    }

    #[Test]
    public function the_manufacturers_of_every_component_of_an_assembly_are_listed_down_to_the_last_level(): void
    {
        $ecotone = ProductDatabase::bootstrap();
        [$pen, $refill, $spring, $barrel, $clip] = [self::published($ecotone), self::published($ecotone), self::published($ecotone), self::published($ecotone), self::published($ecotone)];
        $this->compose($ecotone, $pen, $refill);
        $this->compose($ecotone, $pen, $spring);
        $this->compose($ecotone, $pen, $barrel);
        $this->compose($ecotone, $barrel, $clip);
        foreach ([$inkWorks, $springCo, $plast, $metal, $brand] = [PartyId::random(), PartyId::random(), PartyId::random(), PartyId::random(), PartyId::random()] as $party) {
            ProductDatabase::knowParty($party);
        }
        $this->link($ecotone, $refill, 'manufacturer', $inkWorks);
        $this->link($ecotone, $spring, 'manufacturer', $springCo);
        $this->link($ecotone, $barrel, 'manufacturer', $plast);
        $this->link($ecotone, $clip, 'manufacturer', $metal);
        $this->link($ecotone, $clip, 'importer', $brand);
        $this->link($ecotone, $pen, 'brand-owner', $brand);
        $ended = $this->link($ecotone, $spring, 'manufacturer', $inkWorks, Validity::between(self::date(self::PUBLISHED_FROM), self::date('2026-12-31T23:59:59+00:00')));

        $manufacturers = $this->queries($ecotone)->partiesOfComponents(new FindPartiesOfComponents($pen, ProductPartyRole::manufacturer(), self::date(self::ASKED_AT)));

        $byComponent = [];
        foreach ($manufacturers as $record) {
            $byComponent[(string) $record->component] = [(string) $record->party, $record->level, (string) $record->assembly];
        }
        self::assertEquals([
            (string) $refill => [(string) $inkWorks, 1, (string) $pen],
            (string) $spring => [(string) $springCo, 1, (string) $pen],
            (string) $barrel => [(string) $plast, 1, (string) $pen],
            (string) $clip => [(string) $metal, 2, (string) $barrel],
        ], $byComponent, 'the pen\'s own brand owner, the clip\'s importer and an ended link are left out');
        self::assertCount(5, $this->queries($ecotone)->partiesOfComponents(new FindPartiesOfComponents($pen, at: self::date(self::ASKED_AT))), 'every role');
        self::assertCount(5, $this->queries($ecotone)->partiesOfComponents(new FindPartiesOfComponents($pen, ProductPartyRole::manufacturer(), self::date('2026-12-15T00:00:00+00:00'))), 'the ended link while it held');
        self::assertContainsOnlyInstancesOf(ComponentPartyRecord::class, $manufacturers);
        self::assertNotNull($ended);
    }

    #[Test]
    public function the_products_of_a_party_follow_the_validity_of_its_links(): void
    {
        $ecotone = ProductDatabase::bootstrap();
        ProductDatabase::knowParty($party = PartyId::random());
        [$older, $newer] = [self::published($ecotone), self::published($ecotone)];
        $link = $this->link($ecotone, $older, 'manufacturer', $party);
        $this->link($ecotone, $newer, 'manufacturer', $party, Validity::from(self::date('2027-03-01T00:00:00+00:00')));
        $this->link($ecotone, $newer, 'importer', $party);
        $ecotone->getGateway(ProductPartyLinkGateway::class)->invalidate(new InvalidateProductPartyLink($link, self::date('2027-02-28T23:59:59+00:00'), self::date(self::AT)));

        $productsAt = fn(string $at, ?ProductPartyRole $role = null): array => array_map(
            static fn(ProductPartyLinkRecord $record): string => $record->role . ' ' . $record->product,
            $this->queries($ecotone)->productsOf(new FindProductsOfParty($party, $role, self::date($at))),
        );

        self::assertEqualsCanonicalizing(['manufacturer ' . $older, 'importer ' . $newer], $productsAt('2027-02-28T23:59:59+00:00'));
        self::assertEqualsCanonicalizing(['manufacturer ' . $newer], $productsAt('2027-03-01T00:00:00+00:00', ProductPartyRole::manufacturer()));
        $rejected = new AddProductPartyLink(ProductPartyLinkId::random(), $newer, ProductPartyRole::manufacturer(), $party, self::date(self::AT), Validity::from(self::date('2027-06-01T00:00:00+00:00')));
        $this->expectException(ProductPartyLinkNotAllowed::class);
        $ecotone->getGateway(ProductPartyLinkGateway::class)->add($rejected);
    }

    private function receive(FlowTestSupport $ecotone, string $publicName, PartyId $party, string $eventId, int $version = 1): void
    {
        $example = JsonSchemaContract::examples(self::PARTY_SCHEMAS . $publicName . '.json')[0];
        $ecotone->publishEventWithRoutingKey($publicName, ['id' => (string) $party, 'version' => $version] + $example, metadata: [MessageHeaders::PUBLIC_EVENT_ID => $eventId]);
    }

    private function drainPartyEvents(FlowTestSupport $ecotone): void
    {
        $ecotone->run(ProductConfig::PARTY_EVENTS, ExecutionPollingMetadata::createWithFinishWhenNoMessages()->withStopOnError(true));
    }

    private function link(FlowTestSupport $ecotone, ProductIdentifier $product, string $role, PartyId $party, ?Validity $validity = null): ProductPartyLinkId
    {
        $id = ProductPartyLinkId::random();
        $ecotone->getGateway(ProductPartyLinkGateway::class)->add(new AddProductPartyLink($id, $product, ProductPartyRole::of($role), $party, self::date(self::AT), $validity ?? Validity::from(self::date(self::PUBLISHED_FROM))));

        return $id;
    }

    private function compose(FlowTestSupport $ecotone, ProductIdentifier $assembly, ProductIdentifier $component): void
    {
        $ecotone->getGateway(ProductRelationshipGateway::class)->add(new AddProductRelationship(ProductRelationshipId::random(), $assembly, ProductRelationshipType::CONSISTS_OF, $component, self::date(self::AT), Quantity::of(1, Unit::pieces()), Validity::from(self::date(self::PUBLISHED_FROM))));
    }

    private function queries(FlowTestSupport $ecotone): ProductQueriesGateway
    {
        return $ecotone->getGateway(ProductQueriesGateway::class);
    }

    private static function published(FlowTestSupport $ecotone): ProductIdentifier
    {
        $definition = Definitions::pen();
        $ecotone->getGateway(ProductDefinitionGateway::class)->defineDraft(new DefineDraft($definition, self::date(self::AT)));
        $ecotone->getGateway(ProductDefinitionGateway::class)->publishVersion(new PublishVersion($definition->id(), self::date(self::PUBLISHED_FROM), self::date(self::AT)));

        return $definition->id();
    }

    private static function date(string $date): \DateTimeImmutable
    {
        return new \DateTimeImmutable($date);
    }
}
