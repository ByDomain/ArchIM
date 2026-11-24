<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Ordering\PublishedLanguage\Query;

use Assert\Assertion;
use ByDomain\ArchIM\Ordering\PublishedLanguage\OrderStatuses;
use ByDomain\ArchIM\Ordering\PublishedLanguage\RoleInOrder;

/** Does the party play the role at order level in an order of one of the processes, in one of the statuses? */
final readonly class HasOrderFor
{
    /** @param string[] $processIds checked to be a list */
    public function __construct(
        public string $partyId,
        public RoleInOrder $role,
        public array $processIds,
        public OrderStatuses $inStatuses,
    ) {
        Assertion::notBlank(trim($partyId), 'Party id must not be empty');
        Assertion::true(array_is_list($processIds), 'Process ids must be a list');
        Assertion::allString($processIds, 'Process ids must be strings');
    }
}
