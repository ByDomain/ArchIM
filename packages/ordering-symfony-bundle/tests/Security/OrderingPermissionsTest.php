<?php

declare(strict_types=1);

namespace ArchIM\OrderingSymfonyBundle\Security;

use ArchIM\SecuritySymfonyBundle\Catalogue\CataloguedPermission;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class OrderingPermissionsTest extends TestCase
{
    /** A viewer reads orders, an editor and an administrator place and change them. */
    #[Test]
    public function ordering_s_permissions_are_held_everywhere_by_the_roles_shipped(): void
    {
        $catalogue = new OrderingPermissions();

        self::assertSame('ordering', $catalogue->module());
        self::assertSame(
            [
                'ordering.view' => [['viewer', 'editor', 'administrator'], []],
                'ordering.order' => [['editor', 'administrator'], []],
            ],
            array_combine(
                array_map(static fn(CataloguedPermission $permission): string => $permission->permission, $catalogue->permissions()),
                array_map(static fn(CataloguedPermission $permission): array => [$permission->defaultRoles, $permission->resourceKinds], $catalogue->permissions()),
            ),
        );
    }
}
