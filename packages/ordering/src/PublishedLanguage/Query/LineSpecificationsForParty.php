<?php

declare(strict_types=1);

namespace ArchIM\Ordering\PublishedLanguage\Query;

use ArchIM\Ordering\PublishedLanguage\RoleInOrder;
use Assert\Assertion;

/** Specifications of every line of the process's orders in which the party plays the role at order level. */
final readonly class LineSpecificationsForParty
{
    public function __construct(
        public string $partyId,
        public RoleInOrder $role,
        public string $processId,
    ) {
        Assertion::notBlank(trim($partyId), 'Party id must not be empty');
        Assertion::notBlank(trim($processId), 'Process id must not be empty');
    }
}
