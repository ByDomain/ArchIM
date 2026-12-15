<?php

declare(strict_types=1);

namespace ArchIM\OrderingSymfonyBundle\Security;

use ArchIM\SecuritySymfonyBundle\Catalogue\CataloguedPermission;
use ArchIM\SecuritySymfonyBundle\Catalogue\PermissionCatalogue;

/**
 * Ordering's permissions, as its catalogue gives them to Access (ADR 0017), each held everywhere: no order is a
 * resource a grant is scoped to. Its module is named `ordering`, as Access names modules.
 */
final class OrderingPermissions implements PermissionCatalogue
{
    public const string MODULE = 'ordering';

    /** Read orders and find them. */
    public const string VIEW = 'ordering.view';

    /** Place orders, add and remove their lines, confirm and cancel them. */
    public const string ORDER = 'ordering.order';

    public function module(): string
    {
        return self::MODULE;
    }

    public function permissions(): array
    {
        return [
            new CataloguedPermission(self::VIEW, 'Read and find orders', ['viewer', 'editor', 'administrator']),
            new CataloguedPermission(self::ORDER, 'Place orders, add and remove their lines, confirm and cancel them', ['editor', 'administrator']),
        ];
    }
}
