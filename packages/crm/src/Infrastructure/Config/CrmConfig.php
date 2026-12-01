<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Crm\Infrastructure\Config;

use Ecotone\Dbal\DbalBackedMessageChannelBuilder;
use Ecotone\Messaging\Channel\SimpleMessageChannelBuilder;

/**
 * Channels of CRM, internal to it, so DBAL channels in CRM's database. The runtime package loads `extensionObjects()`
 * and runs their consumers (`ecotone:run <channel>`); model tests use `inMemory()` instead.
 *
 * - `crm.party_events` carries Party's public events CRM follows (`CrmParties`), received over the Distributed Bus, so
 *   that a failure is retried without blocking other consumers.
 */
final class CrmConfig
{
    public const string PARTY_EVENTS = 'crm.party_events';

    /** @return list<object> */
    public static function extensionObjects(): array
    {
        return [DbalBackedMessageChannelBuilder::create(self::PARTY_EVENTS)];
    }

    /** @return list<object> */
    public static function inMemory(): array
    {
        return [SimpleMessageChannelBuilder::createQueueChannel(self::PARTY_EVENTS)];
    }
}
