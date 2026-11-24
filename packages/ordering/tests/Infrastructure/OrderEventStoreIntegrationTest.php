<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Ordering\Infrastructure;

use ByDomain\ArchIM\Messaging\Outbox\OutboxConfig;
use ByDomain\ArchIM\Messaging\Reply\ReplyTo;
use ByDomain\ArchIM\Ordering\Fixture\FailOnConfirmation;
use ByDomain\ArchIM\Ordering\Fixture\Orders;
use ByDomain\ArchIM\Ordering\Fixture\RecordingDistributedBus;
use ByDomain\ArchIM\Ordering\Infrastructure\Config\OrderingConfig;
use ByDomain\ArchIM\Ordering\Infrastructure\ReadModel\OrdersProjection;
use ByDomain\ArchIM\Ordering\PublishedLanguage\FulfillmentStatus;
use ByDomain\ArchIM\Ordering\PublishedLanguage\OrderGateway;
use ByDomain\ArchIM\Ordering\PublishedLanguage\OrderId;
use ByDomain\ArchIM\Ordering\PublishedLanguage\OrderStatus;
use ByDomain\ArchIM\Ordering\PublishedLanguage\UpdateFulfillmentState;
use Ecotone\Lite\Test\FlowTestSupport;
use Ecotone\Messaging\Endpoint\ExecutionPollingMetadata;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Orders in the PDO event store on real PostgreSQL: the stream, the projection row, the public event outbox and the
 * reply channel are written in one transaction.
 */
#[Group('integration')]
final class OrderEventStoreIntegrationTest extends TestCase
{
    protected function setUp(): void
    {
        OrderingDatabase::requireDatabase($this);
    }

    #[Test]
    public function an_order_is_stored_as_its_events_and_read_back_whole(): void
    {
        $ecotone = OrderingDatabase::bootstrap();
        $orderId = OrderId::random();

        $this->orders($ecotone)->createOrder(Orders::create($orderId, new ReplyTo('crm.reply', ['caseId' => 'c-1'], service: 'crm')));
        $this->orders($ecotone)->confirm($orderId);

        self::assertSame(2, OrderingDatabase::eventsOf((string) $orderId), 'placed and confirmed');
        self::assertSame(OrderStatus::CONFIRMED, $this->orders($ecotone)->stateOf($orderId)->status);
        self::assertEquals(Orders::line()->toArray()['pricing'], $this->orders($ecotone)->linesOf($orderId)[0]->pricing->toArray());
        self::assertSame('confirmed', $this->projectedStatus($orderId));
    }

    #[Test]
    public function the_order_its_projection_and_its_public_event_commit_together_and_a_failure_leaves_none(): void
    {
        $failure = new FailOnConfirmation();
        $ecotone = OrderingDatabase::bootstrap($failure);
        $confirmed = OrderId::random();
        $failed = OrderId::random();
        $this->orders($ecotone)->createOrder(Orders::create($confirmed));
        $this->orders($ecotone)->createOrder(Orders::create($failed));
        $before = OrderingDatabase::outboxRows(OutboxConfig::CHANNEL);

        $this->orders($ecotone)->confirm($confirmed);
        $failure->fail = true;
        try {
            $this->orders($ecotone)->confirm($failed);
            self::fail('The confirmation was expected to fail.');
        } catch (\RuntimeException $exception) {
            self::assertSame('Failure after the order was confirmed.', $exception->getMessage());
        }

        self::assertSame($before + 1, OrderingDatabase::outboxRows(OutboxConfig::CHANNEL), 'only the committed confirmation left a public event');
        self::assertSame(2, OrderingDatabase::eventsOf((string) $confirmed));
        self::assertSame(1, OrderingDatabase::eventsOf((string) $failed), 'the failed confirmation left no event');
        self::assertSame('confirmed', $this->projectedStatus($confirmed));
        self::assertSame('draft', $this->projectedStatus($failed), 'nor a projection change');
    }

    #[Test]
    public function the_reply_waits_in_the_durable_reply_channel_until_forwarded(): void
    {
        $distributedBus = new RecordingDistributedBus();
        $ecotone = OrderingDatabase::bootstrap(recordedBus: $distributedBus);
        $orderId = OrderId::random();
        $this->orders($ecotone)->createOrder(Orders::create($orderId, new ReplyTo('crm.reply', ['caseId' => 'c-1'], service: 'crm')));
        $this->orders($ecotone)->confirm($orderId);
        $before = OrderingDatabase::outboxRows(OutboxConfig::durableChannelName(OrderingConfig::ASYNC_CHANNEL));

        $this->orders($ecotone)->updateFulfillmentState(new UpdateFulfillmentState($orderId, FulfillmentStatus::COMPLETED));

        self::assertSame($before + 1, OrderingDatabase::outboxRows(OutboxConfig::durableChannelName(OrderingConfig::ASYNC_CHANNEL)));
        self::assertSame([], $distributedBus->sentCommands);
        self::assertSame('fulfilled', $this->projectedStatus($orderId));

        $ecotone->run(OutboxConfig::durableChannelName(OrderingConfig::ASYNC_CHANNEL), ExecutionPollingMetadata::createWithFinishWhenNoMessages());
        $ecotone->run(OrderingConfig::ASYNC_CHANNEL, ExecutionPollingMetadata::createWithFinishWhenNoMessages());

        $replies = array_values(array_filter($distributedBus->sentCommands, static fn(array $command): bool => $command['payload']['orderId'] === (string) $orderId));
        self::assertCount(1, $replies);
        self::assertSame('fulfilled', $replies[0]['payload']['status']);
    }

    private function projectedStatus(OrderId $orderId): string|false
    {
        return OrderingDatabase::connection()->fetchOne('SELECT status FROM ' . OrdersProjection::TABLE . ' WHERE order_id = ?', [(string) $orderId]);
    }

    private function orders(FlowTestSupport $ecotone): OrderGateway
    {
        return $ecotone->getGateway(OrderGateway::class);
    }
}
