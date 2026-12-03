<?php

declare(strict_types=1);

namespace ArchIM\Ordering\RoleValidation;

use ArchIM\Ordering\PublishedLanguage\Fulfillment\RoleValidationPolicy;

final class AlwaysValidRolePolicy implements RoleValidationPolicy
{
    public function validate(array $parties): void {}
}
