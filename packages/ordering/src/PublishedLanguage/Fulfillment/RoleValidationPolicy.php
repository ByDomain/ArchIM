<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Ordering\PublishedLanguage\Fulfillment;

use ByDomain\ArchIM\Ordering\PublishedLanguage\PartyInOrder;

/**
 * SPI: the roles a process allows, at order level or at line level. The module that defines the process implements
 * it together with its role catalogue and registers it for its process id; without a registration every role is
 * allowed.
 */
interface RoleValidationPolicy
{
    /**
     * @param list<PartyInOrder> $parties
     *
     * @throws \DomainException when the parties do not play the roles the process requires
     */
    public function validate(array $parties): void;
}
