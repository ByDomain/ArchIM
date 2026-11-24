<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Ordering;

use ByDomain\ArchIM\Messaging\Reply\ReplyTo;
use ByDomain\ArchIM\Ordering\Event\OrderReachedFinalState;
use ByDomain\ArchIM\Ordering\Fixture\Orderer;
use ByDomain\ArchIM\Ordering\Fixture\Orders;
use ByDomain\ArchIM\Ordering\Fixture\RecordingDistributedBus;
use ByDomain\ArchIM\Ordering\Infrastructure\Config\OrderingConfig;
use ByDomain\ArchIM\Ordering\Infrastructure\Converter\OrderReachedFinalStateConverter;
use ByDomain\ArchIM\Ordering\PublishedLanguage\FulfillmentStatus;
use ByDomain\ArchIM\Ordering\PublishedLanguage\Issue;
use ByDomain\ArchIM\Ordering\PublishedLanguage\OrderFinished;
use ByDomain\ArchIM\Ordering\PublishedLanguage\OrderGateway;
use ByDomain\ArchIM\Ordering\PublishedLanguage\OrderId;
use ByDomain\ArchIM\Ordering\PublishedLanguage\OrderStatus;
use ByDomain\ArchIM\Ordering\PublishedLanguage\UpdateFulfillmentState;
use Ecotone\Lite\Test\FlowTestSupport;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class OrderFinishedReplyTest extends TestCase
{
    private const string ORDERER = 'case-1';

    #[Test]
    public function the_orderer_gets_the_reply_after_the_order_is_fulfilled_not_within_the_state_change(): void
    {
        $ecotone = $this->bootstrap();
        $orderId = $this->confirmedOrder($ecotone, $this->localReply());

        $this->orders($ecotone)->updateFulfillmentState(new UpdateFulfillmentState($orderId, FulfillmentStatus::COMPLETED));
        self::assertSame([], $this->replies($ecotone), 'the reply waits in the ordering channel');

        $ecotone->run(OrderingConfig::ASYNC_CHANNEL);

        self::assertEquals([new OrderFinished($orderId, Orders::PROCESS, OrderStatus::FULFILLED, [], ['attempt' => '1'])], $this->replies($ecotone));
    }

    #[Test]
    public function the_reply_of_a_failed_fulfillment_carries_its_issues(): void
    {
        $ecotone = $this->bootstrap();
        $orderId = $this->confirmedOrder($ecotone, $this->localReply());
        $issue = Issue::error('PARTNER_UNAVAILABLE', new \DateTimeImmutable('2026-11-24T10:00:00+00:00'));

        $this->orders($ecotone)->updateFulfillmentState(new UpdateFulfillmentState($orderId, FulfillmentStatus::FAILED, [$issue]));
        $ecotone->run(OrderingConfig::ASYNC_CHANNEL);

        $reply = $this->replies($ecotone)[0];
        self::assertTrue($reply->isFailed());
        self::assertEquals([$issue], $reply->issues);
    }

    #[Test]
    public function a_cancelled_order_replies_once_and_a_fulfilled_one_does_not_reply_again_when_cancelled(): void
    {
        $ecotone = $this->bootstrap();
        $cancelled = $this->confirmedOrder($ecotone, $this->localReply());
        $fulfilled = $this->confirmedOrder($ecotone, $this->localReply());
        $this->orders($ecotone)->cancel($cancelled);
        $this->orders($ecotone)->updateFulfillmentState(new UpdateFulfillmentState($fulfilled, FulfillmentStatus::COMPLETED));
        $this->orders($ecotone)->cancel($fulfilled);

        $ecotone->run(OrderingConfig::ASYNC_CHANNEL);

        self::assertSame(
            [[(string) $cancelled, OrderStatus::CANCELLED], [(string) $fulfilled, OrderStatus::FULFILLED]],
            array_map(static fn(OrderFinished $reply): array => [(string) $reply->orderId, $reply->status], $this->replies($ecotone)),
        );
    }

    #[Test]
    public function a_repeated_final_report_sends_no_second_reply(): void
    {
        $ecotone = $this->bootstrap();
        $orderId = $this->confirmedOrder($ecotone, $this->localReply());
        $this->orders($ecotone)->updateFulfillmentState(new UpdateFulfillmentState($orderId, FulfillmentStatus::COMPLETED));
        $this->orders($ecotone)->updateFulfillmentState(new UpdateFulfillmentState($orderId, FulfillmentStatus::COMPLETED));

        $ecotone->run(OrderingConfig::ASYNC_CHANNEL);

        self::assertCount(1, $this->replies($ecotone));
    }

    #[Test]
    public function an_order_without_a_reply_address_replies_to_nobody(): void
    {
        $ecotone = $this->bootstrap();
        $orderId = $this->confirmedOrder($ecotone, null);

        $this->orders($ecotone)->updateFulfillmentState(new UpdateFulfillmentState($orderId, FulfillmentStatus::COMPLETED));

        self::assertSame([], array_filter($ecotone->getRecordedEvents(), static fn(object $event): bool => $event instanceof OrderReachedFinalState));
    }

    #[Test]
    public function an_orderer_in_another_deployment_gets_the_reply_as_json_over_the_distributed_bus(): void
    {
        $distributedBus = new RecordingDistributedBus();
        $ecotone = OrderingTestSupport::bootstrap(distributedBus: $distributedBus);
        $orderId = $this->confirmedOrder($ecotone, new ReplyTo('crm.service_order_finished', ['caseId' => 'c-1'], ['attempt' => '1'], service: 'crm'));
        $issue = Issue::warning('LATE', new \DateTimeImmutable('2026-11-24T10:00:00+00:00'), ['days' => 2]);

        $this->orders($ecotone)->updateFulfillmentState(new UpdateFulfillmentState($orderId, FulfillmentStatus::COMPLETED, [$issue]));
        $ecotone->run(OrderingConfig::ASYNC_CHANNEL);

        self::assertSame(
            [[
                'service' => 'crm',
                'routingKey' => 'crm.service_order_finished',
                'payload' => [
                    'orderId' => (string) $orderId,
                    'processId' => Orders::PROCESS,
                    'status' => 'fulfilled',
                    'failed' => false,
                    'issues' => [['code' => 'LATE', 'severity' => 'warning', 'foundAt' => '2026-11-24T10:00:00+00:00', 'context' => ['days' => 2]]],
                    'context' => ['attempt' => '1'],
                ],
                'metadata' => ['reply.target.caseId' => 'c-1'],
            ]],
            $distributedBus->sentCommands,
        );
        self::assertEquals(OrderFinished::fromArray($distributedBus->sentCommands[0]['payload']), new OrderFinished($orderId, Orders::PROCESS, OrderStatus::FULFILLED, [$issue], ['attempt' => '1']));
    }

    #[Test]
    public function the_event_crossing_the_durable_channel_survives_its_array_form(): void
    {
        $converter = new OrderReachedFinalStateConverter();
        $event = new OrderReachedFinalState(
            OrderId::random(),
            Orders::PROCESS,
            OrderStatus::CANCELLED,
            [Issue::error('X', new \DateTimeImmutable('2026-11-24T10:00:00+00:00'), ['a' => 'b'])],
            new ReplyTo('crm.reply', ['caseId' => 'c-1'], ['attempt' => '1'], 'crm'),
        );

        self::assertEquals($event, $converter->fromArray(json_decode(json_encode($converter->toArray($event), \JSON_THROW_ON_ERROR), true)));
    }

    private function localReply(): ReplyTo
    {
        return new ReplyTo(Orderer::ORDER_FINISHED, ['ordererId' => self::ORDERER], ['attempt' => '1']);
    }

    private function bootstrap(): FlowTestSupport
    {
        $ecotone = OrderingTestSupport::bootstrap();
        $ecotone->withStateFor(new Orderer(self::ORDERER));

        return $ecotone;
    }

    private function confirmedOrder(FlowTestSupport $ecotone, ?ReplyTo $replyTo): OrderId
    {
        $orderId = OrderId::random();
        $this->orders($ecotone)->createOrder(Orders::create($orderId, $replyTo));
        $this->orders($ecotone)->confirm($orderId);

        return $orderId;
    }

    private function orders(FlowTestSupport $ecotone): OrderGateway
    {
        return $ecotone->getGateway(OrderGateway::class);
    }

    /** @return list<OrderFinished> */
    private function replies(FlowTestSupport $ecotone): array
    {
        return $ecotone->getAggregate(Orderer::class, self::ORDERER)->replies();
    }
}
