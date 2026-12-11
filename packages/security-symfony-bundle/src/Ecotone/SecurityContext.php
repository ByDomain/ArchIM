<?php

declare(strict_types=1);

namespace ArchIM\SecuritySymfonyBundle\Ecotone;

use ArchIM\Messaging\Outbox\OutboxConfig;
use Ecotone\Dbal\DbalBackedMessageChannelBuilder;
use Ecotone\Messaging\Attribute\ServiceContext;
use Ecotone\Messaging\Conversion\MediaType;

/**
 * The security bundle's channels in a kernel, each with its consumer (`bin/console ecotone:run <channel>`):
 *
 * - `security.access_events`: Access's public events, received over the Distributed Bus and projected on a DBAL channel
 *   of their own, so a failure neither blocks the kernel's other consumers nor loses the event;
 * - `security.catalogues`: the outbox of the modules' permission catalogues, a forwarding channel (`CatalogueSender`).
 */
final class SecurityContext
{
    public const string ACCESS_EVENTS = 'security.access_events';

    public const string CATALOGUES = 'security.catalogues';

    /** @return list<object> */
    #[ServiceContext]
    public function channels(): array
    {
        return [
            DbalBackedMessageChannelBuilder::create(self::ACCESS_EVENTS),
            DbalBackedMessageChannelBuilder::create(self::CATALOGUES)->withDefaultConversionMediaType(MediaType::APPLICATION_JSON),
            OutboxConfig::forwarding(self::CATALOGUES),
        ];
    }
}
