<?php

declare(strict_types=1);

namespace ArchIM\CrmSymfonyBundle\Ecotone;

use ArchIM\Crm\Infrastructure\CrmAssembly;
use Ecotone\Messaging\Attribute\ServiceContext;

/**
 * CRM's own channels in the kernel (`CrmAssembly::extensionObjects()`): `crm.party_events`, receiving Party's public
 * events, and `crm.party_commands`, the commands to Party forwarded once their transaction committed.
 */
final class CrmContext
{
    /** @return list<object> */
    #[ServiceContext]
    public function channels(): array
    {
        return new CrmAssembly()->extensionObjects();
    }
}
