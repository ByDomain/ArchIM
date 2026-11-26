<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\Infrastructure;

use ByDomain\ArchIM\Messaging\Contract\JsonSchemaContract;
use ByDomain\ArchIM\Messaging\MessageHeaders;
use ByDomain\ArchIM\Messaging\Outbox\OutboxConfig;
use ByDomain\ArchIM\Product\Fixtures\Definitions;
use ByDomain\ArchIM\Product\Fixtures\RecordingDistributedBus;
use ByDomain\ArchIM\Product\ProductDefinition;
use ByDomain\ArchIM\Product\ProductKind;
use ByDomain\ArchIM\Product\PublishedLanguage\Command\DefineDraft;
use ByDomain\ArchIM\Product\PublishedLanguage\Command\PublishVersion;
use ByDomain\ArchIM\Product\PublishedLanguage\Command\WithdrawDefinition;
use ByDomain\ArchIM\Product\PublishedLanguage\ContractTest;
use ByDomain\ArchIM\Product\PublishedLanguage\ProductDefinitionGateway;
use ByDomain\ArchIM\Product\ReadModel\FindDefinitionsValidAt;
use ByDomain\ArchIM\Product\ReadModel\FindVersionValidAt;
use ByDomain\ArchIM\Product\ReadModel\ProductQueriesGateway;
use Ecotone\Lite\Test\FlowTestSupport;
use Ecotone\Messaging\Endpoint\ExecutionPollingMetadata;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Definitions on real PostgreSQL: the stream, the read model of published versions and the public event outbox. */
#[Group('integration')]
final class ProductDefinitionIntegrationTest extends TestCase
{
    private const string DRAFTED_AT = '2026-11-02T09:00:00+00:00';
    private const string PUBLISHED_AT = '2026-11-03T09:00:00+00:00';
    private const string V1_FROM = '2026-12-01T00:00:00+00:00';
    private const string V2_FROM = '2027-03-01T00:00:00+00:00';
    private const string WITHDRAWN_FROM = '2027-09-01T00:00:00+00:00';

    protected function setUp(): void
    {
        ProductDatabase::requireDatabase($this);
    }

    #[Test]
    public function a_definition_is_stored_as_its_events_and_read_back_whole(): void
    {
        $ecotone = ProductDatabase::bootstrap();
        $pen = Definitions::pen();
        $bundle = Definitions::laptopBundle();
        $this->definitions($ecotone)->defineDraft(new DefineDraft($pen, self::date(self::DRAFTED_AT)));
        $this->definitions($ecotone)->defineDraft(new DefineDraft($bundle, self::date(self::DRAFTED_AT)));

        $reloaded = ProductDatabase::bootstrap();

        self::assertEquals($pen, $this->definitions($reloaded)->draftOf($pen->id()));
        self::assertEquals($bundle, $this->definitions($reloaded)->draftOf($bundle->id()));
        self::assertNotNull($reloaded->getAggregate(ProductDefinition::class, (string) $pen->id()));
    }

    #[Test]
    public function the_version_valid_at_a_date_follows_publications_and_the_withdrawal(): void
    {
        $ecotone = ProductDatabase::bootstrap();
        $pen = Definitions::pen(name: 'Pen ' . bin2hex(random_bytes(4)));
        $pro = Definitions::pen($pen->id(), $pen->name() . ' Pro');
        $this->publish($ecotone, $pen, self::V1_FROM);
        $this->publish($ecotone, $pro, self::V2_FROM);
        $this->definitions($ecotone)->withdraw(new WithdrawDefinition($pen->id(), self::date(self::WITHDRAWN_FROM), self::date(self::PUBLISHED_AT)));
        $queries = $ecotone->getGateway(ProductQueriesGateway::class);

        self::assertNull($queries->versionValidAt(new FindVersionValidAt($pen->id(), self::date('2026-11-30T23:59:59+00:00'))));
        $first = $queries->versionValidAt(new FindVersionValidAt($pen->id(), self::date(self::V1_FROM)));
        self::assertNotNull($first);
        self::assertSame(1, $first->versionNumber);
        self::assertEquals($pen, $first->definition);
        self::assertEquals(self::date(self::V2_FROM), $first->validTo, 'closed by the next version');
        self::assertSame(2, $queries->versionValidAt(new FindVersionValidAt($pen->id(), self::date(self::V2_FROM)))?->versionNumber, 'the end is exclusive');
        self::assertNull($queries->versionValidAt(new FindVersionValidAt($pen->id(), self::date(self::WITHDRAWN_FROM))), 'withdrawn');
        self::assertSame([1, 2], array_map(static fn($version): int => $version->versionNumber, $queries->versions($pen->id())));
        self::assertEquals(self::date(self::WITHDRAWN_FROM), $queries->versions($pen->id())[1]->validTo);
    }

    #[Test]
    public function definitions_valid_at_a_date_are_found_by_kind_and_by_a_part_of_their_name(): void
    {
        $ecotone = ProductDatabase::bootstrap();
        $unique = bin2hex(random_bytes(4));
        $pen = Definitions::pen(name: 'Pen ' . $unique . ' 50%_off');
        $this->publish($ecotone, $pen, self::V1_FROM);
        $queries = $ecotone->getGateway(ProductQueriesGateway::class);

        $found = $queries->definitionsValidAt(new FindDefinitionsValidAt(self::date(self::V2_FROM), ProductKind::PRODUCT_TYPE, strtoupper($unique) . ' 50%_'));

        self::assertCount(1, $found);
        self::assertEquals($pen->id(), $found[0]->productId);
        self::assertSame(1, $found[0]->versionNumber);
        self::assertSame([], $queries->definitionsValidAt(new FindDefinitionsValidAt(self::date(self::V2_FROM), ProductKind::PACKAGE_TYPE, $unique)));
        self::assertSame([], $queries->definitionsValidAt(new FindDefinitionsValidAt(self::date(self::DRAFTED_AT), null, $unique)), 'not valid yet');
        self::assertSame([], $queries->definitionsValidAt(new FindDefinitionsValidAt(self::date(self::V2_FROM), null, $unique . ' 50x')), 'wildcards are taken literally');
    }

    #[Test]
    public function the_outbox_forwards_every_public_event_as_its_schema_describes(): void
    {
        ProductDatabase::clearOutbox();
        $distributedBus = new RecordingDistributedBus();
        $ecotone = ProductDatabase::bootstrap($distributedBus);
        foreach ([Definitions::pen(), Definitions::laptopBundle()] as $definition) {
            $this->publish($ecotone, $definition, self::V1_FROM);
            $this->definitions($ecotone)->withdraw(new WithdrawDefinition($definition->id(), self::date(self::V2_FROM), self::date(self::PUBLISHED_AT)));
        }
        self::assertSame([], $distributedBus->published, 'nothing leaves before the forwarder runs');

        $ecotone->run(OutboxConfig::CHANNEL, ExecutionPollingMetadata::createWithFinishWhenNoMessages()->withStopOnError(true));

        $names = [];
        foreach ($distributedBus->published as $message) {
            $names[] = $message['routingKey'];
            JsonSchemaContract::assertMatches(ContractTest::PUBLIC_EVENTS . $message['routingKey'] . '.json', json_decode($message['payload'], true, flags: \JSON_THROW_ON_ERROR));
            self::assertSame('product', $message['metadata'][MessageHeaders::PUBLIC_EVENT_OWNER]);
        }
        self::assertCount(4, array_unique($names), 'every kind of public event travelled');
        self::assertSame(0, ProductDatabase::outboxRows());
    }

    private function publish(FlowTestSupport $ecotone, \ByDomain\ArchIM\Product\Product $definition, string $validFrom): void
    {
        $this->definitions($ecotone)->defineDraft(new DefineDraft($definition, self::date(self::DRAFTED_AT)));
        $this->definitions($ecotone)->publishVersion(new PublishVersion($definition->id(), self::date($validFrom), self::date(self::PUBLISHED_AT)));
    }

    private function definitions(FlowTestSupport $ecotone): ProductDefinitionGateway
    {
        return $ecotone->getGateway(ProductDefinitionGateway::class);
    }

    private static function date(string $date): \DateTimeImmutable
    {
        return new \DateTimeImmutable($date);
    }
}
