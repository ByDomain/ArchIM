<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\Infrastructure;

use ByDomain\ArchIM\Messaging\Contract\JsonSchemaContract;
use ByDomain\ArchIM\Messaging\Outbox\OutboxConfig;
use ByDomain\ArchIM\Product\Fixtures\Definitions;
use ByDomain\ArchIM\Product\Fixtures\RecordingDistributedBus;
use ByDomain\ArchIM\Product\Infrastructure\Config\ProductConfig;
use ByDomain\ArchIM\Product\PartyLink\ProductPartyRole;
use ByDomain\ArchIM\Product\ProductIdentifier;
use ByDomain\ArchIM\Product\ProductRelationship;
use ByDomain\ArchIM\Product\PublishedLanguage\Command\AddProductPartyLink;
use ByDomain\ArchIM\Product\PublishedLanguage\Command\AddProductRelationship;
use ByDomain\ArchIM\Product\PublishedLanguage\Command\DefineDraft;
use ByDomain\ArchIM\Product\PublishedLanguage\Command\InvalidateProductPartyLink;
use ByDomain\ArchIM\Product\PublishedLanguage\Command\InvalidateProductRelationship;
use ByDomain\ArchIM\Product\PublishedLanguage\Command\PublishVersion;
use ByDomain\ArchIM\Product\PublishedLanguage\Command\WithdrawDefinition;
use ByDomain\ArchIM\Product\PublishedLanguage\ContractTest;
use ByDomain\ArchIM\Product\PublishedLanguage\Exception\ProductRelationshipNotAllowed;
use ByDomain\ArchIM\Product\PublishedLanguage\PartyId;
use ByDomain\ArchIM\Product\PublishedLanguage\ProductDefinitionGateway;
use ByDomain\ArchIM\Product\PublishedLanguage\ProductPartyLinkGateway;
use ByDomain\ArchIM\Product\PublishedLanguage\ProductPartyLinkId;
use ByDomain\ArchIM\Product\PublishedLanguage\ProductRelationshipGateway;
use ByDomain\ArchIM\Product\PublishedLanguage\ProductRelationshipId;
use ByDomain\ArchIM\Product\ReadModel\ComponentRecord;
use ByDomain\ArchIM\Product\ReadModel\FindComponents;
use ByDomain\ArchIM\Product\ReadModel\FindRelatedProducts;
use ByDomain\ArchIM\Product\ReadModel\FindWhereUsed;
use ByDomain\ArchIM\Product\ReadModel\ProductQueriesGateway;
use ByDomain\ArchIM\Product\ReadModel\WhereUsedRecord;
use ByDomain\ArchIM\Product\Relationship\ProductRelationshipType;
use ByDomain\ArchIM\Quantity\Quantity;
use ByDomain\ArchIM\Quantity\Unit;
use ByDomain\ArchIM\Validity;
use Ecotone\Lite\Test\FlowTestSupport;
use Ecotone\Messaging\Endpoint\ExecutionPollingMetadata;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Relationships on real PostgreSQL: the pen of the Product card, exploded and used, the defining policies against the
 * read models, the clean-up after a withdrawal through the `product.housekeeping` DBAL channel and the public events through the
 * outbox.
 */
#[Group('integration')]
final class ProductRelationshipIntegrationTest extends TestCase
{
    private const string AT = '2026-11-10T09:00:00+00:00';
    private const string PUBLISHED_FROM = '2026-12-01T00:00:00+00:00';
    private const string ASKED_AT = '2027-01-15T12:00:00+00:00';

    protected function setUp(): void
    {
        ProductDatabase::requireDatabase($this);
    }

    #[Test]
    public function a_multi_level_composition_is_exploded_with_multiplied_quantities_and_its_parts_are_used_up_to_the_top(): void
    {
        $ecotone = ProductDatabase::bootstrap();
        [$pen, $refill, $spring, $barrel, $clip] = self::published($ecotone, 5);
        $this->compose($ecotone, $pen, $refill, 1);
        $this->compose($ecotone, $pen, $spring, 2);
        $this->compose($ecotone, $pen, $barrel, 1);
        $this->compose($ecotone, $barrel, $clip, 3);
        $queries = $ecotone->getGateway(ProductQueriesGateway::class);

        self::assertEqualsCanonicalizing(
            [(string) $refill, (string) $spring, (string) $barrel],
            array_map(static fn(ComponentRecord $c): string => (string) $c->component, $queries->components(new FindComponents($pen, at: self::date(self::ASKED_AT)))),
            'one level',
        );
        $exploded = $queries->components(new FindComponents($pen, exploded: true, at: self::date(self::ASKED_AT)));
        self::assertCount(4, $exploded);
        $clipRow = array_values(array_filter($exploded, static fn(ComponentRecord $c): bool => (string) $c->component === (string) $clip))[0];
        self::assertSame(2, $clipRow->level);
        self::assertEquals($barrel, $clipRow->assembly);
        self::assertSame(0, bccomp('3', $clipRow->totalQuantity->amount, 10));
        self::assertSame(0, bccomp('2', array_values(array_filter($exploded, static fn(ComponentRecord $c): bool => (string) $c->component === (string) $spring))[0]->quantity->amount, 10));
        self::assertSame(
            [[(string) $barrel, 1], [(string) $pen, 2]],
            array_map(static fn(WhereUsedRecord $w): array => [(string) $w->assembly, $w->level], $queries->whereUsed(new FindWhereUsed($clip, transitive: true, at: self::date(self::ASKED_AT)))),
        );
        self::assertCount(1, $queries->whereUsed(new FindWhereUsed($clip, at: self::date(self::ASKED_AT))), 'directly');
        self::assertSame([], $queries->components(new FindComponents($pen, at: self::date('2026-11-01T00:00:00+00:00'))), 'not valid yet');
    }

    #[Test]
    public function a_symmetric_relationship_is_seen_from_both_products_and_policies_read_the_database(): void
    {
        $ecotone = ProductDatabase::bootstrap();
        [$adapter, $stroller, $pen, $barrel] = self::published($ecotone, 4);
        $relationships = $ecotone->getGateway(ProductRelationshipGateway::class);
        $relationships->add(new AddProductRelationship(ProductRelationshipId::random(), $adapter, ProductRelationshipType::COMPATIBLE_WITH, $stroller, self::date(self::AT)));
        $queries = $ecotone->getGateway(ProductQueriesGateway::class);

        $fromStroller = $queries->relatedProducts(new FindRelatedProducts($stroller, ProductRelationshipType::COMPATIBLE_WITH, self::date(self::ASKED_AT)));
        self::assertCount(1, $fromStroller);
        self::assertEquals($adapter, $fromStroller[0]->to);
        self::assertSame([], $queries->relatedProducts(new FindRelatedProducts($stroller, ProductRelationshipType::REPLACED_BY, self::date(self::ASKED_AT))));
        self::assertNotNull(ProductDatabase::bootstrap()->getAggregate(ProductRelationship::class, $fromStroller[0]->relationshipId));

        foreach ([
            'duplicate' => new AddProductRelationship(ProductRelationshipId::random(), $stroller, ProductRelationshipType::COMPATIBLE_WITH, $adapter, self::date(self::AT)),
            'undefined' => new AddProductRelationship(ProductRelationshipId::random(), $pen, ProductRelationshipType::ACCESSORY_FOR, Definitions::pen()->id(), self::date(self::AT)),
        ] as $case => $command) {
            try {
                $relationships->add($command);
                self::fail($case . ' must be rejected');
            } catch (ProductRelationshipNotAllowed) {
            }
        }
        $this->compose($ecotone, $pen, $barrel, 1);
        $this->expectException(ProductRelationshipNotAllowed::class);
        $this->compose($ecotone, $barrel, $pen, 1);
    }

    #[Test]
    public function a_withdrawal_ends_each_relationship_in_its_own_message_through_the_database_channel(): void
    {
        ProductDatabase::clearHousekeeping();
        $ecotone = ProductDatabase::bootstrap();
        [$pen, $refill] = self::published($ecotone, 2);
        $this->compose($ecotone, $pen, $refill, 1);
        $ecotone->getGateway(ProductRelationshipGateway::class)->add(new AddProductRelationship(ProductRelationshipId::random(), $refill, ProductRelationshipType::SPARE_PART_FOR, $pen, self::date(self::AT), validity: Validity::from(self::date(self::PUBLISHED_FROM))));

        $ecotone->getGateway(ProductDefinitionGateway::class)->withdraw(new WithdrawDefinition($pen, self::date('2027-03-01T00:00:00+00:00'), self::date(self::AT)));
        self::assertSame(1, ProductDatabase::housekeepingMessages(), 'the withdrawal, enqueued in its transaction');

        $failing = ProductDatabase::bootstrap(extraService: new FailOnSecondRelationshipInvalidated());
        try {
            $failing->run(ProductConfig::HOUSEKEEPING, ExecutionPollingMetadata::createWithFinishWhenNoMessages()->withStopOnError(true));
            self::fail('The second relationship must fail');
        } catch (\RuntimeException) {
        }
        self::assertSame(1, $this->endedRelationshipsOf($pen), 'the first relationship stays ended: one transaction per relationship');
        self::assertSame(1, ProductDatabase::housekeepingMessages(), 'the failed one waits to be retried');

        $consumer = ProductDatabase::bootstrap();
        $consumer->run(ProductConfig::HOUSEKEEPING, ExecutionPollingMetadata::createWithFinishWhenNoMessages()->withStopOnError(true));

        self::assertSame(0, ProductDatabase::housekeepingMessages());
        $queries = $consumer->getGateway(ProductQueriesGateway::class);
        self::assertCount(1, $queries->components(new FindComponents($pen, at: self::date('2027-02-28T23:59:59+00:00'))));
        self::assertSame([], $queries->components(new FindComponents($pen, at: self::date('2027-03-01T00:00:00+00:00'))), 'ended with the definition');
        self::assertSame([], $queries->relatedProducts(new FindRelatedProducts($refill, at: self::date('2027-03-01T00:00:00+00:00'))));
    }

    #[Test]
    public function a_withdrawal_that_fails_leaves_no_housekeeping_message(): void
    {
        ProductDatabase::clearHousekeeping();
        [$pen] = self::published(ProductDatabase::bootstrap(), 1);
        $failing = ProductDatabase::bootstrap(extraService: new FailOnDefinitionWithdrawn());

        try {
            $failing->getGateway(ProductDefinitionGateway::class)->withdraw(new WithdrawDefinition($pen, self::date('2027-03-01T00:00:00+00:00'), self::date(self::AT)));
            self::fail('The withdrawal must fail');
        } catch (\RuntimeException) {
        }

        self::assertSame(0, ProductDatabase::housekeepingMessages());
        self::assertNotNull(ProductDatabase::bootstrap()->getGateway(ProductQueriesGateway::class)->versionValidAt(new \ByDomain\ArchIM\Product\ReadModel\FindVersionValidAt($pen, self::date('2027-03-01T00:00:00+00:00'))), 'not withdrawn');
    }

    #[Test]
    public function every_public_event_leaves_through_the_outbox_as_its_schema_describes(): void
    {
        ProductDatabase::clearOutbox();
        $distributedBus = new RecordingDistributedBus();
        $ecotone = ProductDatabase::bootstrap($distributedBus);
        [$pen, $refill] = self::published($ecotone, 2);
        $composition = ProductRelationshipId::random();
        $ecotone->getGateway(ProductRelationshipGateway::class)->add(new AddProductRelationship($composition, $pen, ProductRelationshipType::CONSISTS_OF, $refill, self::date(self::AT), Quantity::of(1, Unit::pieces())));
        $ecotone->getGateway(ProductRelationshipGateway::class)->invalidate(new InvalidateProductRelationship($composition, self::date('2027-01-31T00:00:00+00:00'), self::date(self::AT)));
        ProductDatabase::knowParty($maker = PartyId::random());
        $link = ProductPartyLinkId::random();
        $ecotone->getGateway(ProductPartyLinkGateway::class)->add(new AddProductPartyLink($link, $refill, ProductPartyRole::manufacturer(), $maker, self::date(self::AT)));
        $ecotone->getGateway(ProductPartyLinkGateway::class)->invalidate(new InvalidateProductPartyLink($link, self::date('2027-01-31T00:00:00+00:00'), self::date(self::AT)));
        $bundle = Definitions::laptopBundle();
        self::publish($ecotone, $bundle);
        $ecotone->getGateway(ProductDefinitionGateway::class)->withdraw(new WithdrawDefinition($bundle->id(), self::date('2027-02-01T00:00:00+00:00'), self::date(self::AT)));
        $ecotone->getGateway(ProductDefinitionGateway::class)->withdraw(new WithdrawDefinition($pen, self::date('2027-03-01T00:00:00+00:00'), self::date(self::AT)));

        $ecotone->run(OutboxConfig::CHANNEL, ExecutionPollingMetadata::createWithFinishWhenNoMessages()->withStopOnError(true));

        $names = [];
        foreach ($distributedBus->published as $message) {
            $names[] = $message['routingKey'];
            JsonSchemaContract::assertMatches(ContractTest::PUBLIC_EVENTS . $message['routingKey'] . '.json', json_decode($message['payload'], true, flags: \JSON_THROW_ON_ERROR));
        }
        self::assertCount(\count(iterator_to_array(ContractTest::schema_provider())), array_unique($names), 'every kind of public event travelled');
        ProductDatabase::clearHousekeeping();
    }

    private function endedRelationshipsOf(ProductIdentifier $product): int
    {
        return (int) ProductDatabase::connection()->fetchOne(
            'SELECT count(DISTINCT relationship_id) FROM product_relationships WHERE (from_id = ? OR to_id = ?) AND valid_to IS NOT NULL',
            [(string) $product, (string) $product],
        );
    }

    private function compose(FlowTestSupport $ecotone, ProductIdentifier $assembly, ProductIdentifier $component, int $quantity): void
    {
        $ecotone->getGateway(ProductRelationshipGateway::class)->add(new AddProductRelationship(ProductRelationshipId::random(), $assembly, ProductRelationshipType::CONSISTS_OF, $component, self::date(self::AT), Quantity::of($quantity, Unit::pieces()), Validity::from(self::date(self::PUBLISHED_FROM))));
    }

    /** @return list<ProductIdentifier> */
    private static function published(FlowTestSupport $ecotone, int $count): array
    {
        $ids = [];
        for ($i = 0; $i < $count; ++$i) {
            $definition = Definitions::pen();
            self::publish($ecotone, $definition);
            $ids[] = $definition->id();
        }

        return $ids;
    }

    private static function publish(FlowTestSupport $ecotone, \ByDomain\ArchIM\Product\Product $definition): void
    {
        $ecotone->getGateway(ProductDefinitionGateway::class)->defineDraft(new DefineDraft($definition, self::date(self::AT)));
        $ecotone->getGateway(ProductDefinitionGateway::class)->publishVersion(new PublishVersion($definition->id(), self::date(self::PUBLISHED_FROM), self::date(self::AT)));
    }

    private static function date(string $date): \DateTimeImmutable
    {
        return new \DateTimeImmutable($date);
    }
}
