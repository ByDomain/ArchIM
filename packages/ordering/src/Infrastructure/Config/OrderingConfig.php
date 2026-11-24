<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Ordering\Infrastructure\Config;

use ByDomain\ArchIM\Messaging\Outbox\OutboxConfig;
use Ecotone\Amqp\AmqpBackedMessageChannelBuilder;
use Ecotone\AnnotationFinder\Attribute\Environment;
use Ecotone\Messaging\Attribute\ServiceContext;
use Ecotone\Messaging\Channel\SimpleMessageChannelBuilder;

/**
 * The `ordering.replies` channel carries `OrderReachedFinalState` to `OrderFinishedReplier`. In a deployment it is an
 * AMQP channel behind a DBAL outbox (`OutboxConfig::durable()`): consumers `ecotone:run ordering.replies_dbal`
 * (forwarding) and `ecotone:run ordering.replies`. In tests it is an in-memory queue.
 *
 * It must not be named after the service: the Distributed Bus consumer of the `ordering` service is an endpoint named
 * `ordering`, and Ecotone rejects a channel of the same name.
 */
final class OrderingConfig
{
    public const string ASYNC_CHANNEL = 'ordering.replies';

    /** Ecotone service name of the Ordering deployment, the target of fulfillers' Distributed Bus commands. */
    public const string SERVICE_NAME = 'ordering';

    /** @return list<object> */
    #[ServiceContext]
    #[Environment(['prod', 'dev'])]
    public function channels(): array
    {
        return [AmqpBackedMessageChannelBuilder::create(self::ASYNC_CHANNEL), ...OutboxConfig::durable(self::ASYNC_CHANNEL)];
    }

    #[ServiceContext]
    #[Environment(['test'])]
    public function testChannel(): SimpleMessageChannelBuilder
    {
        return SimpleMessageChannelBuilder::createQueueChannel(self::ASYNC_CHANNEL);
    }
}
