<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Ordering\RoleValidation;

use ByDomain\ArchIM\Ordering\PublishedLanguage\PartyInOrder;

trait RoleCountHelper
{
    /** @param PartyInOrder[] $parties */
    private function countByRole(array $parties): array
    {
        $counts = [];
        foreach ($parties as $p) {
            foreach ($p->roles() as $role) {
                $counts[$role->name] = ($counts[$role->name] ?? 0) + 1;
            }
        }

        return $counts;
    }
}
