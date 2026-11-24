<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Ordering\Infrastructure\Distributed;

use ByDomain\ArchIM\Infrastructure\Converter\JsonArrayConverter;
use ByDomain\ArchIM\Messaging\Outbox\OutboxConfig;
use ByDomain\ArchIM\Messaging\Reply\ReplyTo;
use ByDomain\ArchIM\Ordering\Fixture\Orders;
use ByDomain\ArchIM\Ordering\Fixture\Remote\RemoteFulfiller;
use ByDomain\ArchIM\Ordering\Fixture\Remote\RemoteOrderer;
use ByDomain\ArchIM\Ordering\Infrastructure\Config\OrderingConfig;
use ByDomain\ArchIM\Ordering\Infrastructure\OrderingDatabase;
use ByDomain\ArchIM\Ordering\PublishedLanguage\OrderGateway;
use ByDomain\ArchIM\Ordering\PublishedLanguage\OrderId;
use ByDomain\ArchIM\Ordering\PublishedLanguage\OrderLine;
use ByDomain\ArchIM\Ordering\PublishedLanguage\OrderLineId;
use ByDomain\ArchIM\Ordering\PublishedLanguage\OrderLineSpecification;
use ByDomain\ArchIM\Ordering\PublishedLanguage\OrderStatus;
use ByDomain\ArchIM\Quantity\Quantity;
use ByDomain\ArchIM\Quantity\Unit;
use Ecotone\Amqp\Distribution\AmqpDistributedBusConfiguration;
use Ecotone\Lite\EcotoneLite;
use Ecotone\Lite\Test\FlowTestSupport;
use Ecotone\Messaging\Config\ModulePackageList;
use Ecotone\Messaging\Config\ServiceConfiguration;
use Ecotone\Messaging\Endpoint\ExecutionPollingMetadata;
use Enqueue\AmqpExt\AmqpConnectionFactory;
use Interop\Amqp\AmqpQueue;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;

/**
 * The whole remote flow on PostgreSQL and RabbitMQ, between two services that know each other only through messages:
 * Ordering publishes the confirmed order, a fulfiller in `flow_crm` reports the outcome with
 * `ordering.update_fulfillment_state`, and the orderer in `flow_crm` receives `OrderFinished` at its reply address.
 */
#[Group('integration')]
final class RemoteFulfillmentFlowIntegrationTest extends TestCase
{
    private const string CRM = 'flow_crm';

    private static string $amqpDsn;

    private string $process;

    public static function setUpBeforeClass(): void
    {
        self::$amqpDsn = getenv('AMQP_DSN') ?: 'amqp://archim:archim@localhost:55672/%2f';
    }

    protected function setUp(): void
    {
        try {
            OrderingDatabase::connection()->executeQuery('SELECT 1');
            $context = new AmqpConnectionFactory(['dsn' => self::$amqpDsn])->createContext();
            // messages left by an earlier, failed run would be consumed first
            foreach ([OrderingConfig::SERVICE_NAME, self::CRM] as $service) {
                $queue = $context->createQueue('distributed_' . $service);
                $queue->addFlag(AmqpQueue::FLAG_DURABLE);
                $context->declareQueue($queue);
                $context->purgeQueue($queue);
            }
            $context->close();
        } catch (\Throwable $exception) {
            if (getenv('CI') !== false) {
                self::fail('PostgreSQL or RabbitMQ is not available in CI: ' . $exception->getMessage());
            }
            self::markTestSkipped('PostgreSQL or RabbitMQ is not available: ' . $exception->getMessage());
        }

        // the test database is shared: other tests leave public events and replies in these outboxes
        OrderingDatabase::clearOutboxes();

        $this->process = 'remote-' . Uuid::uuid4()->toString();
    }

    #[Test]
    public function a_fulfiller_and_an_orderer_in_another_service_fulfil_and_fail_orders_through_messages_only(): void
    {
        $ordering = $this->orderingService();
        $crm = $this->crmService();
        // both consumers declare their queue bindings, as running deployments would have done
        $this->consume($ordering, OrderingConfig::SERVICE_NAME);
        $this->consume($crm, self::CRM);
        $crm->withStateFor(new RemoteOrderer('case-ok'));
        $crm->withStateFor(new RemoteOrderer('case-failed'));
        $fulfilled = $this->confirmedOrder($ordering, 'case-ok', 'succeed');
        $failed = $this->confirmedOrder($ordering, 'case-failed', 'fail');

        $ordering->run(OutboxConfig::CHANNEL, ExecutionPollingMetadata::createWithFinishWhenNoMessages());   // forwards the public events
        $this->consume($crm, self::CRM);                                                                      // the fulfiller reports the outcomes
        $this->consume($ordering, OrderingConfig::SERVICE_NAME);                                              // Ordering applies them
        $ordering->run(OutboxConfig::durableChannelName(OrderingConfig::ASYNC_CHANNEL), ExecutionPollingMetadata::createWithFinishWhenNoMessages());
        $ordering->run(OrderingConfig::ASYNC_CHANNEL, ExecutionPollingMetadata::createWithFinishWhenNoMessages()); // sends the replies
        $this->consume($crm, self::CRM);                                                                      // the orderer receives them

        $orders = $ordering->getGateway(OrderGateway::class);
        self::assertSame(OrderStatus::FULFILLED, $orders->stateOf($fulfilled)->status);
        self::assertTrue($orders->stateOf($failed)->isFailed());

        $replyOk = $crm->getAggregate(RemoteOrderer::class, 'case-ok')->replies();
        $replyFailed = $crm->getAggregate(RemoteOrderer::class, 'case-failed')->replies();
        self::assertCount(1, $replyOk);
        self::assertSame([(string) $fulfilled, 'fulfilled', false, ['case' => 'case-ok']], [$replyOk[0]['orderId'], $replyOk[0]['status'], $replyOk[0]['failed'], $replyOk[0]['context']]);
        self::assertCount(1, $replyFailed);
        self::assertSame([(string) $failed, 'cancelled', true, 'PARTNER_UNAVAILABLE'], [$replyFailed[0]['orderId'], $replyFailed[0]['status'], $replyFailed[0]['failed'], $replyFailed[0]['issues'][0]['code']]);
    }

    private function confirmedOrder(FlowTestSupport $ordering, string $caseId, string $outcome): OrderId
    {
        $orderId = OrderId::random();
        $orders = $ordering->getGateway(OrderGateway::class);
        $orders->createOrder(Orders::create(
            $orderId,
            new ReplyTo(RemoteOrderer::ORDER_FINISHED, ['caseId' => $caseId], ['case' => $caseId], service: self::CRM),
            $this->process,
            [new OrderLine(OrderLineId::random(), 'coffee-machine-service', Quantity::of(1, Unit::pieces()), OrderLineSpecification::of(['outcome' => $outcome]))],
        ));
        $orders->confirm($orderId);

        return $orderId;
    }

    private function orderingService(): FlowTestSupport
    {
        return OrderingDatabase::bootstrap(distributed: true);
    }

    private function crmService(): FlowTestSupport
    {
        return EcotoneLite::bootstrapFlowTesting(
            classesToResolve: [RemoteFulfiller::class, RemoteOrderer::class, JsonArrayConverter::class],
            containerOrAvailableServices: [
                new RemoteFulfiller($this->process),
                new JsonArrayConverter(),
                AmqpConnectionFactory::class => new AmqpConnectionFactory(['dsn' => self::$amqpDsn]),
            ],
            configuration: ServiceConfiguration::createWithDefaults()
                ->withServiceName(self::CRM)
                ->withSkippedModulePackageNames(ModulePackageList::allPackagesExcept([ModulePackageList::AMQP_PACKAGE, ModulePackageList::ASYNCHRONOUS_PACKAGE]))
                ->withExtensionObjects([AmqpDistributedBusConfiguration::createPublisher(), AmqpDistributedBusConfiguration::createConsumer()]),
            addInMemoryStateStoredRepository: true,
        );
    }

    private function consume(FlowTestSupport $service, string $serviceName): void
    {
        $service->run($serviceName, ExecutionPollingMetadata::createWithFinishWhenNoMessages()->withExecutionTimeLimitInMilliseconds(3000)->withStopOnError(true));
    }

}
