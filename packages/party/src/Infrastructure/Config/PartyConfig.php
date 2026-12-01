<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Infrastructure\Config;

use ByDomain\ArchIM\Messaging\Outbox\OutboxConfig;
use Ecotone\Amqp\AmqpBackedMessageChannelBuilder;
use Ecotone\Messaging\Channel\SimpleMessageChannelBuilder;

/**
 * Party's own asynchronous channels. The runtime package loads `extensionObjects()` and runs their consumers
 * (`ecotone:run <channel>`); tests use `durableInMemory()` or `inMemory()` instead.
 *
 * - `party.replies` carries the outcomes of commands from other deployments to their `replyTo` (ADR 0012). A reply must
 *   not be lost (outbox.md), so it is an AMQP channel behind a DBAL outbox (`OutboxConfig::durable()`), as Ordering's
 *   replies: written to `party.replies_dbal` in the transaction of Party's change, forwarded to the broker once it
 *   committed and for as long as the broker is down, then sent by `ecotone:run party.replies`. Not named `party`: that
 *   is the endpoint of the Distributed Bus consumer of the service.
 */
final class PartyConfig
{
    public const string REPLIES = 'party.replies';

    /** @return list<object> */
    public static function extensionObjects(): array
    {
        return [AmqpBackedMessageChannelBuilder::create(self::REPLIES), ...OutboxConfig::durable(self::REPLIES)];
    }

    /**
     * The DBAL outbox in front of an in-memory queue standing in for the broker, for tests on PostgreSQL.
     *
     * @return list<object>
     */
    public static function durableInMemory(): array
    {
        return [SimpleMessageChannelBuilder::createQueueChannel(self::REPLIES), ...OutboxConfig::durable(self::REPLIES)];
    }

    /** @return list<object> */
    public static function inMemory(): array
    {
        return [SimpleMessageChannelBuilder::createQueueChannel(self::REPLIES)];
    }
}
