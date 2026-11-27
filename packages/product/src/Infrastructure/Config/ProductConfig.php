<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\Infrastructure\Config;

use Ecotone\Dbal\DbalBackedMessageChannelBuilder;
use Ecotone\Messaging\Channel\SimpleMessageChannelBuilder;

/**
 * Channels of Product, internal to it, so DBAL channels in Product's database. The runtime package loads
 * `extensionObjects()` and runs their consumers (`ecotone:run <channel>`); model tests use `inMemory()` instead.
 *
 * - `product.housekeeping` carries work Product does after a change, outside the change's transaction (ending the
 *   relationships of a withdrawn definition, one message per relationship).
 * - `product.party_events` carries Party's public events Product follows (`KnownParties`), received over the
 *   Distributed Bus, so that a failure is retried without blocking other consumers.
 */
final class ProductConfig
{
    public const string HOUSEKEEPING = 'product.housekeeping';
    public const string PARTY_EVENTS = 'product.party_events';

    /** @return list<object> */
    public static function extensionObjects(): array
    {
        return [DbalBackedMessageChannelBuilder::create(self::HOUSEKEEPING), DbalBackedMessageChannelBuilder::create(self::PARTY_EVENTS)];
    }

    /** @return list<object> */
    public static function inMemory(): array
    {
        return [SimpleMessageChannelBuilder::createQueueChannel(self::HOUSEKEEPING), SimpleMessageChannelBuilder::createQueueChannel(self::PARTY_EVENTS)];
    }
}
