<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Ordering\Infrastructure\ReadModel;

use ByDomain\ArchIM\Ordering\Fixture\Orders;
use ByDomain\ArchIM\Ordering\Infrastructure\OrderingDatabase;
use ByDomain\ArchIM\Ordering\PublishedLanguage\OrderGateway;
use ByDomain\ArchIM\Ordering\PublishedLanguage\OrderId;
use ByDomain\ArchIM\Ordering\PublishedLanguage\OrderLineId;
use ByDomain\ArchIM\Ordering\PublishedLanguage\OrderLineSpecification;
use ByDomain\ArchIM\Ordering\PublishedLanguage\OrderQueriesGateway;
use ByDomain\ArchIM\Ordering\PublishedLanguage\OrderStatus;
use ByDomain\ArchIM\Ordering\PublishedLanguage\OrderStatuses;
use ByDomain\ArchIM\Ordering\PublishedLanguage\Query\HasActiveOrderFor;
use ByDomain\ArchIM\Ordering\PublishedLanguage\Query\HasOrderFor;
use ByDomain\ArchIM\Ordering\PublishedLanguage\Query\LineSpecificationsForParty;
use ByDomain\ArchIM\Ordering\PublishedLanguage\RoleInOrder;
use ByDomain\ArchIM\Quantity\Quantity;
use ByDomain\ArchIM\Quantity\Unit;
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

    /** @param list<\ByDomain\ArchIM\Ordering\PublishedLanguage\OrderLine> $lines */
    private function order(array $lines = []): OrderId
    {
        $orderId = OrderId::random();
        $this->orders()->createOrder(Orders::create($orderId, processId: $this->process, lines: $lines));

        return $orderId;
    }

    /** @param array<string, string> $attributes */
    private function lineWith(array $attributes): \ByDomain\ArchIM\Ordering\PublishedLanguage\OrderLine
    {
        return new \ByDomain\ArchIM\Ordering\PublishedLanguage\OrderLine(OrderLineId::random(), 'coffee-machine-service', Quantity::of(1, Unit::pieces()), OrderLineSpecification::of($attributes));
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
