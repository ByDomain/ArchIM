<?php

declare(strict_types=1);

namespace ArchIM\SecuritySymfonyBundle\Ecotone;

use ArchIM\Messaging\ModuleAddresses;
use Ecotone\Messaging\Attribute\Asynchronous;
use Ecotone\Messaging\Attribute\Parameter\Reference;
use Ecotone\Messaging\Conversion\MediaType;
use Ecotone\Modelling\Attribute\CommandHandler;
use Ecotone\Modelling\DistributedBus;

/**
 * Forwards a module's permission catalogue to Access over the Distributed Bus (`access.replace_permission_catalogue`,
 * ADR 0017), from the kernel's outbox: `archim:security:publish-catalogues` stores it on the DBAL channel
 * `security.catalogues`, a forwarding channel (`OutboxConfig::forwarding()`), whose consumer
 * (`ecotone:run security.catalogues`) sends it. While it cannot be delivered (the broker down, or Access deployed
 * later, so that no queue is bound for it yet) it stays there and is retried every 30 seconds, never dead-lettered:
 * the order in which the deployments are made does not matter. Access is reached at its address (`ModuleAddresses`),
 * resolved when the catalogue is forwarded.
 */
final readonly class CatalogueSender
{
    public const string ACCESS = 'access';

    public const string SEND = 'security.send_permission_catalogue';

    public const string REPLACE_PERMISSION_CATALOGUE = 'access.replace_permission_catalogue';

    public function __construct(private ModuleAddresses $addresses) {}

    /** @param array<string, mixed> $catalogue the command, as Access's contract gives it */
    #[Asynchronous(SecurityContext::CATALOGUES)]
    #[CommandHandler(self::SEND, endpointId: 'security.catalogues.send')]
    public function send(array $catalogue, #[Reference] DistributedBus $distributedBus): void
    {
        $distributedBus->sendCommand(
            $this->addresses->of(self::ACCESS),
            self::REPLACE_PERMISSION_CATALOGUE,
            json_encode($catalogue, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE),
            MediaType::APPLICATION_JSON,
        );
    }
}
