<?php

declare(strict_types=1);

namespace ArchIM\Ordering\Infrastructure\ReadModel;

use ArchIM\Ordering\Fixture\Orders;
use ArchIM\Ordering\Infrastructure\OrderingDatabase;
use ArchIM\Ordering\PublishedLanguage\FulfillmentStatus;
use ArchIM\Ordering\PublishedLanguage\Issue;
use ArchIM\Ordering\PublishedLanguage\OrderGateway;
use ArchIM\Ordering\PublishedLanguage\OrderId;
use ArchIM\Ordering\PublishedLanguage\OrderLine;
use ArchIM\Ordering\PublishedLanguage\OrderLineId;
use ArchIM\Ordering\PublishedLanguage\OrderLineSpecification;
use ArchIM\Ordering\PublishedLanguage\OrderQueriesGateway;
use ArchIM\Ordering\PublishedLanguage\OrderStatus;
use ArchIM\Ordering\PublishedLanguage\OrderStatuses;
use ArchIM\Ordering\PublishedLanguage\OrderSummary;
use ArchIM\Ordering\PublishedLanguage\Query\FindOrders;
use ArchIM\Ordering\PublishedLanguage\Query\HasActiveOrderFor;
use ArchIM\Ordering\PublishedLanguage\Query\HasOrderFor;
use ArchIM\Ordering\PublishedLanguage\Query\LineSpecificationsForParty;
use ArchIM\Ordering\PublishedLanguage\RemoveLine;
use ArchIM\Ordering\PublishedLanguage\RoleInOrder;
use ArchIM\Ordering\PublishedLanguage\UpdateFulfillmentState;
use ArchIM\Quantity\Quantity;
use ArchIM\Quantity\Unit;
use Ecotone\Lite\Test\FlowTestSupport;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;

/**
 * Queries across orders on real PostgreSQL, answered from the synchronous `OrdersProjection`. The test database is shared,
 * so every test orders in a process of its own.
 */
#[Group('integration')]
final class DbalOrderQueriesIntegrationTest extends TestCase
{
    private FlowTestSupport $ecotone;
    private string $process;

    protected function setUp(): void
    {
        OrderingDatabase::requireDatabase($this);

        $this->process = 'process-' . Uuid::uuid4()->toString();
        $this->ecotone = OrderingDatabase::bootstrap();
    }

    #[Test]
    public function an_order_is_found_for_a_party_in_its_order_level_role_process_and_status(): void
    {
        $orderId = $this->order();
        $this->orders()->confirm($orderId);
        $orderer = RoleInOrder::of(RoleInOrder::ORDERER);
        $confirmed = OrderStatuses::of(OrderStatus::CONFIRMED);

        self::assertTrue($this->queries()->hasOrderFor(new HasOrderFor(Orders::ORDERER_PARTY, $orderer, [$this->process, 'another'], $confirmed)));
        self::assertFalse($this->queries()->hasOrderFor(new HasOrderFor(Orders::ORDERER_PARTY, $orderer, [$this->process], OrderStatuses::of(OrderStatus::FULFILLED))), 'other status');
        self::assertFalse($this->queries()->hasOrderFor(new HasOrderFor(Orders::ORDERER_PARTY, RoleInOrder::of(RoleInOrder::EXECUTOR), [$this->process], $confirmed)), 'other role');
        self::assertFalse($this->queries()->hasOrderFor(new HasOrderFor(Orders::EXECUTOR_PARTY, $orderer, [$this->process], $confirmed)), 'other party');
        self::assertFalse($this->queries()->hasOrderFor(new HasOrderFor(Orders::ORDERER_PARTY, $orderer, ['another'], $confirmed)), 'other process');
        self::assertFalse($this->queries()->hasOrderFor(new HasOrderFor(Orders::ORDERER_PARTY, $orderer, [], $confirmed)), 'no process');
        self::assertFalse($this->queries()->hasOrderFor(new HasOrderFor(Orders::ORDERER_PARTY, $orderer, [$this->process], OrderStatuses::of())), 'no status');
    }

    #[Test]
    public function a_party_of_a_line_only_does_not_have_the_order(): void
    {
        $this->order(lines: [Orders::line(parties: [Orders::contactOnLine()])]);

        self::assertFalse($this->queries()->hasOrderFor(new HasOrderFor(
            Orders::CONTACT_PARTY,
            RoleInOrder::of(RoleInOrder::DELIVERY_CONTACT),
            [$this->process],
            OrderStatuses::active(),
        )));
    }

    #[Test]
    public function an_active_order_is_found_by_an_attribute_of_one_of_its_lines(): void
    {
        $orderId = $this->order(lines: [Orders::line(), $this->lineWith(['serialNumber' => 'SN-1'])]);

        self::assertTrue($this->queries()->hasActiveOrderFor(new HasActiveOrderFor([$this->process], 'serialNumber', 'SN-1')));
        self::assertFalse($this->queries()->hasActiveOrderFor(new HasActiveOrderFor([$this->process], 'serialNumber', 'SN-2')), 'other value');
        self::assertFalse($this->queries()->hasActiveOrderFor(new HasActiveOrderFor(['another'], 'serialNumber', 'SN-1')), 'other process');

        $this->orders()->cancel($orderId);

        self::assertFalse($this->queries()->hasActiveOrderFor(new HasActiveOrderFor([$this->process], 'serialNumber', 'SN-1')), 'cancelled is not active');
    }

    #[Test]
    public function the_specifications_of_every_line_of_the_partys_orders_are_listed(): void
    {
        $this->order(lines: [$this->lineWith(['serialNumber' => 'SN-1']), $this->lineWith(['serialNumber' => 'SN-2'])]);
        $this->order(lines: [$this->lineWith(['serialNumber' => 'SN-3'])]);

        $specifications = $this->queries()->lineSpecificationsForParty(new LineSpecificationsForParty(Orders::ORDERER_PARTY, RoleInOrder::of(RoleInOrder::PAYER), $this->process));

        $serials = array_map(static fn(OrderLineSpecification $specification): mixed => $specification->get('serialNumber'), $specifications);
        sort($serials);
        self::assertSame(['SN-1', 'SN-2', 'SN-3'], $serials);
        self::assertSame([], $this->queries()->lineSpecificationsForParty(new LineSpecificationsForParty(Orders::EXECUTOR_PARTY, RoleInOrder::of(RoleInOrder::PAYER), $this->process)));
    }

    #[Test]
    public function an_order_is_read_as_it_stands(): void
    {
        $kept = Orders::line();
        $removed = Orders::line();
        $orderId = $this->order(lines: [$kept, $removed]);
        $this->orders()->removeLine(new RemoveLine($orderId, $removed->id));
        $this->orders()->confirm($orderId);
        $failure = Issue::error('carrier-unavailable', new \DateTimeImmutable('2026-12-01T10:00:00+00:00'), ['carrier' => 'DHL']);
        $this->orders()->updateFulfillmentState(new UpdateFulfillmentState($orderId, FulfillmentStatus::FAILED, [$failure]));

        $order = $this->queries()->order($orderId);

        self::assertNotNull($order);
        self::assertTrue($order->orderId->equals($orderId));
        self::assertSame($this->process, $order->processId);
        self::assertSame(OrderStatus::CANCELLED, $order->status);
        self::assertSame([$failure->toArray()], array_map(static fn(Issue $issue): array => $issue->toArray(), $order->issues));
        self::assertSame(Orders::create($orderId)->parties[0]->toArray(), $order->parties[0]->toArray());
        self::assertCount(\count(Orders::create($orderId)->parties), $order->parties);
        self::assertSame([$kept->toArray()], array_map(static fn(OrderLine $line): array => $line->toArray(), $order->lines));
        self::assertNull($this->queries()->order(OrderId::random()), 'no order of that id');
    }

    /** The issues are the fulfiller's of the last progress; an order the orderer cancels has none, as its reply says. */
    #[Test]
    public function an_order_cancelled_by_its_orderer_is_read_without_the_issues_reported_before(): void
    {
        $orderId = $this->order();
        $this->orders()->confirm($orderId);
        $late = Issue::warning('technician-late', new \DateTimeImmutable('2026-12-01T10:00:00+00:00'), ['minutes' => 30]);
        $this->orders()->updateFulfillmentState(new UpdateFulfillmentState($orderId, FulfillmentStatus::IN_PROGRESS, [$late]));
        self::assertCount(1, $this->queries()->order($orderId)->issues ?? [], 'reported with the progress');

        $this->orders()->cancel($orderId);

        $order = $this->queries()->order($orderId);
        self::assertNotNull($order);
        self::assertSame(OrderStatus::CANCELLED, $order->status);
        self::assertSame([], $order->issues);
    }

    #[Test]
    public function orders_are_found_by_a_party_a_role_a_process_and_a_status(): void
    {
        $draft = $this->order();
        $confirmed = $this->order();
        $this->orders()->confirm($confirmed);
        $found = fn(FindOrders $query): array => array_map(static fn(OrderSummary $order): string => (string) $order->orderId, $this->queries()->find($query));
        $both = [(string) $draft, (string) $confirmed];
        sort($both);

        self::assertSame($both, $found(new FindOrders(processId: $this->process)), 'by its ids');
        self::assertSame([(string) $confirmed], $found(new FindOrders(processId: $this->process, status: OrderStatus::CONFIRMED)));
        self::assertSame($both, $found(new FindOrders(partyId: Orders::ORDERER_PARTY, processId: $this->process)), 'in any role');
        self::assertSame($both, $found(new FindOrders(partyId: Orders::ORDERER_PARTY, role: RoleInOrder::of(RoleInOrder::ORDERER), processId: $this->process)));
        self::assertSame([], $found(new FindOrders(partyId: Orders::ORDERER_PARTY, role: RoleInOrder::of(RoleInOrder::EXECUTOR), processId: $this->process)), 'not in that role');
        self::assertSame($both, $found(new FindOrders(role: RoleInOrder::of(RoleInOrder::EXECUTOR), processId: $this->process)), 'a role any party plays');
        self::assertSame([], $found(new FindOrders(partyId: Orders::CONTACT_PARTY, processId: $this->process)), 'a party of no order');
        self::assertSame([], $found(new FindOrders(processId: 'another-' . $this->process)), 'another process');
    }

    /** @param list<\ArchIM\Ordering\PublishedLanguage\OrderLine> $lines */
    private function order(array $lines = []): OrderId
    {
        $orderId = OrderId::random();
        $this->orders()->createOrder(Orders::create($orderId, processId: $this->process, lines: $lines));

        return $orderId;
    }

    /** @param array<string, string> $attributes */
    private function lineWith(array $attributes): \ArchIM\Ordering\PublishedLanguage\OrderLine
    {
        return new \ArchIM\Ordering\PublishedLanguage\OrderLine(OrderLineId::random(), 'coffee-machine-service', Quantity::of(1, Unit::pieces()), OrderLineSpecification::of($attributes));
    }

    private function queries(): OrderQueriesGateway
    {
        return $this->ecotone->getGateway(OrderQueriesGateway::class);
    }

    private function orders(): OrderGateway
    {
        return $this->ecotone->getGateway(OrderGateway::class);
    }

}
