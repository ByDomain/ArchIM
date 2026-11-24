<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Messaging\Outbox;

use Ecotone\Dbal\DbalBackedMessageChannelBuilder;
use Ecotone\Messaging\Attribute\ServiceContext;
use Ecotone\Messaging\Channel\CombinedMessageChannel;

/**
 * Outbox channels of a module's deployment. Every module has its own database, so the channel names are the same
 * in every deployment and its rows stay in the module's own `enqueue` table.
 *
 * - `CHANNEL`: public events on their way to the Distributed Bus (`PublicEventOutbox`).
 * - `durable()`: a module's own asynchronous channel that must not lose a message, e.g. a reply to an orderer:
 *   a DBAL channel combined in front of the module's channel under its name, so handlers keep their
 *   `#[Asynchronous('<name>')]` and a message reaches `<name>` only after the transaction committed.
 *
 * The runtime package loads this namespace; tests that need the outbox add `extensionObjects()` themselves.
 */
final class OutboxConfig
{
    public const string CHANNEL = 'archim.public_events';

    /** @return list<object> */
    #[ServiceContext]
    public function outboxChannels(): array
    {
        return self::extensionObjects();
    }

    /** @return list<object> */
    public static function extensionObjects(): array
    {
        return [DbalBackedMessageChannelBuilder::create(self::CHANNEL)];
    }

    public static function durableChannelName(string $channelName): string
    {
        return $channelName . '_dbal';
    }

    /**
     * Routes `$channelName` through its DBAL outbox. The channel `$channelName` itself (AMQP in deployment, an
     * in-memory queue in tests) is declared by the module.
     *
     * @return list<object>
     */
    public static function durable(string $channelName): array
    {
        $outbox = self::durableChannelName($channelName);

        return [
            DbalBackedMessageChannelBuilder::create($outbox),
            CombinedMessageChannel::create($channelName, [$outbox, $channelName]),
        ];
    }
}
