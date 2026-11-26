<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\Infrastructure\Config;

use Ecotone\Dbal\DbalBackedMessageChannelBuilder;
use Ecotone\Messaging\Channel\SimpleMessageChannelBuilder;

/**
 * Channels of Product. `product.housekeeping` carries work Product does after a change, outside the change's
 * transaction (ending the relationships of a withdrawn definition, one message per relationship). It is internal to
 * Product, so a DBAL channel in Product's database: the runtime package loads `extensionObjects()` and runs the
 * channel's consumer (`ecotone:run product.housekeeping`). Model tests use `inMemory()` instead.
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
