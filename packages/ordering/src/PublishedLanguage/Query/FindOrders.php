<?php

declare(strict_types=1);

namespace ArchIM\Ordering\PublishedLanguage\Query;

use ArchIM\Ordering\PublishedLanguage\OrderStatus;
use ArchIM\Ordering\PublishedLanguage\RoleInOrder;

/**
 * The orders matching every criterion given: a party at order level (in the role, when one is given, or in any), a
 * role played by any party at order level, a process, a status. With none given, every order.
 */
final readonly class FindOrders
{
    public function __construct(
        public ?string $partyId = null,
        public ?RoleInOrder $role = null,
        public ?string $processId = null,
        public ?OrderStatus $status = null,
    ) {}
}
