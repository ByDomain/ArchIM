<?php

declare(strict_types=1);

namespace ArchIM\Product\Infrastructure\Config;

use Ecotone\Dbal\DbalBackedMessageChannelBuilder;
use Ecotone\Messaging\Channel\SimpleMessageChannelBuilder;

/**
 * Channels of Product, internal to it, so DBAL channels in Product's database. The runtime package loads
 * `extensionObjects()` and runs their consumers (`ecotone:run <channel>`); model tests use `inMemory()` instead.
 *
 * - `product.housekeeping` carries work Product does after a change, outside the change's transaction (ending the
 *   relationships of a withdrawn definition, one message per relationship).
 *
 * Product follows no other module's public events (ADR 0021).
 */
final class ProductConfig
{
    public const string HOUSEKEEPING = 'product.housekeeping';

    /** @return list<object> */
    public static function extensionObjects(): array
    {
        return [DbalBackedMessageChannelBuilder::create(self::HOUSEKEEPING)];
    }

    /** @return list<object> */
    public static function inMemory(): array
    {
        return [SimpleMessageChannelBuilder::createQueueChannel(self::HOUSEKEEPING)];
    }
}
