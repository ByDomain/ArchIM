<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Ordering\PublishedLanguage;

use ByDomain\ArchIM\Contract\Ordering\OrderingContract;
use ByDomain\ArchIM\Messaging\Contract\JsonSchemaContract;
use ByDomain\ArchIM\Messaging\PublicEvent as PublicEventContract;
use ByDomain\ArchIM\Messaging\PublicEventPayload;
use ByDomain\ArchIM\Ordering\Fixture\Orders;
use ByDomain\ArchIM\Ordering\OrderingTestSupport;
use ByDomain\ArchIM\Ordering\PublishedLanguage\PublicEvent\OrderCancelled;
use ByDomain\ArchIM\Ordering\PublishedLanguage\PublicEvent\OrderConfirmed;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** The JSON contracts of Ordering's messages, from both sides: what Ordering sends matches, what the schema allows is accepted. */
final class ContractTest extends TestCase
{
    private const string PUBLIC_EVENTS = OrderingContract::PUBLIC_EVENTS;
    private const string MESSAGES = OrderingContract::DISTRIBUTED;

    /** @return iterable<string, array{string}> */
    public static function schema_provider(): iterable
    {
        foreach ([...glob(self::PUBLIC_EVENTS . '*.json'), ...glob(self::MESSAGES . '*.json')] as $file) {
            if (basename($file) !== 'issue.json') {
                yield basename($file) => [$file];
            }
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
    public function every_public_event_has_a_schema_named_after_it(): void
    {
        foreach (glob(__DIR__ . '/../../src/PublishedLanguage/PublicEvent/*.php') as $file) {
            /** @var class-string<PublicEventContract> $class */
            $class = __NAMESPACE__ . '\\PublicEvent\\' . basename($file, '.php');
            self::assertFileExists(self::PUBLIC_EVENTS . $class::publicName() . '.json');
        }
    }

    #[Test]
    public function the_public_events_ordering_publishes_match_their_schemas(): void
    {
        $ecotone = OrderingTestSupport::bootstrap();
        $orderId = OrderId::random();
        $orders = $ecotone->getGateway(OrderGateway::class);
        $orders->createOrder(Orders::create($orderId, lines: [Orders::line(parties: [Orders::contactOnLine()]), new OrderLine(OrderLineId::random(), 'p', \ByDomain\ArchIM\Quantity\Quantity::of(1, \ByDomain\ArchIM\Quantity\Unit::pieces()), OrderLineSpecification::empty())]));
        $orders->confirm($orderId);
        $orders->removeLine(new RemoveLine($orderId, $orders->linesOf($orderId)[1]->id, 'not needed any more'));
        $orders->cancel($orderId);

        $published = array_values(array_filter($ecotone->getRecordedEvents(), static fn(object $event): bool => $event instanceof PublicEventContract));
        self::assertSame([OrderConfirmed::class, \ByDomain\ArchIM\Ordering\PublishedLanguage\PublicEvent\OrderLineRemoved::class, OrderCancelled::class], array_map(get_class(...), $published));
        foreach ($published as $event) {
            JsonSchemaContract::assertMatches(self::PUBLIC_EVENTS . $event::publicName() . '.json', self::asTransmitted(PublicEventPayload::toJson($event)));
        }
    }

    #[Test]
    public function the_reply_to_an_orderer_in_another_deployment_matches_its_schema_and_reads_back(): void
    {
        $reply = new OrderFinished(OrderId::random(), Orders::PROCESS, OrderStatus::CANCELLED, [Issue::error('PARTNER_UNAVAILABLE', new \DateTimeImmutable('2026-11-24T10:00:00+00:00'), ['region' => 'PL-MA'])], ['attempt' => '1']);

        JsonSchemaContract::assertMatches(self::MESSAGES . 'ordering.order_finished.json', self::asTransmitted(json_encode($reply, \JSON_THROW_ON_ERROR)));
        foreach (JsonSchemaContract::examples(self::MESSAGES . 'ordering.order_finished.json') as $example) {
            self::assertSame($example['status'], OrderFinished::fromArray($example)->status->value);
        }
    }

    #[Test]
    public function every_fulfillment_report_the_schema_allows_is_accepted_and_a_failure_without_issues_is_not(): void
    {
        $schema = self::MESSAGES . 'ordering.update_fulfillment_state.json';

        foreach (JsonSchemaContract::examples($schema) as $example) {
            self::assertSame($example['status'], UpdateFulfillmentState::fromArray($example)->status->value);
        }
        JsonSchemaContract::assertRejects($schema, ['orderId' => (string) OrderId::random(), 'status' => 'failed']);
        JsonSchemaContract::assertRejects($schema, ['orderId' => (string) OrderId::random(), 'status' => 'done']);
    }

    /** @return array<string, mixed> */
    private static function asTransmitted(string $json): array
    {
        return json_decode($json, true, flags: \JSON_THROW_ON_ERROR);
    }
}
