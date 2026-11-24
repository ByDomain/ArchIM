<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Ordering\RoleValidation;

use ByDomain\ArchIM\Ordering\PublishedLanguage\Fulfillment\RoleValidationPolicy;

final class AlwaysValidRolePolicy implements RoleValidationPolicy
{
    public function validate(array $parties): void {}
}
