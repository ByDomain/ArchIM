<?php

declare(strict_types=1);

namespace ArchIM\Ordering\Infrastructure\Config;

use ArchIM\Messaging\Outbox\OutboxConfig;
use Ecotone\Amqp\AmqpBackedMessageChannelBuilder;
use Ecotone\Messaging\Channel\SimpleMessageChannelBuilder;

/**
 * The `ordering.replies` channel carries `OrderReachedFinalState` to `OrderFinishedReplier`. A reply must not be lost
 * (outbox.md), so in a deployment it is an AMQP channel behind a DBAL outbox (`OutboxConfig::durable()`): written to
 * `ordering.replies_dbal` in the transaction of the order's change, forwarded to the broker once it committed and for
 * as long as the broker is down (`ecotone:run ordering.replies_dbal`), then sent by `ecotone:run ordering.replies`. The
 * runtime package loads `extensionObjects()`; tests use `durableInMemory()` or `inMemory()` instead.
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
    public static function extensionObjects(): array
    {
        return [AmqpBackedMessageChannelBuilder::create(self::ASYNC_CHANNEL), ...OutboxConfig::durable(self::ASYNC_CHANNEL)];
    }

    /**
     * The DBAL outbox in front of an in-memory queue standing in for the broker, for tests on PostgreSQL.
     *
     * @return list<object>
     */
    public static function durableInMemory(): array
    {
        return [SimpleMessageChannelBuilder::createQueueChannel(self::ASYNC_CHANNEL), ...OutboxConfig::durable(self::ASYNC_CHANNEL)];
    }

    /** @return list<object> */
    public static function inMemory(): array
    {
        return [SimpleMessageChannelBuilder::createQueueChannel(self::ASYNC_CHANNEL)];
    }
}
