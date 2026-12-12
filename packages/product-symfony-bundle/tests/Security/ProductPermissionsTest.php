<?php

declare(strict_types=1);

namespace ArchIM\ProductSymfonyBundle\Security;

use ArchIM\SecuritySymfonyBundle\Catalogue\CataloguedPermission;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ProductPermissionsTest extends TestCase
{
    /** An editor prepares what an administrator publishes; every permission is held everywhere. */
    #[Test]
    public function product_s_permissions_are_held_everywhere_by_the_roles_shipped(): void
    {
        $catalogue = new ProductPermissions();

        self::assertSame('product', $catalogue->module());
        self::assertSame(
            [
                ProductPermissions::VIEW => [['viewer', 'editor', 'administrator'], []],
                ProductPermissions::DEFINE => [['editor', 'administrator'], []],
                ProductPermissions::PUBLISH => [['administrator'], []],
            ],
            array_combine(
                array_map(static fn(CataloguedPermission $permission): string => $permission->permission, $catalogue->permissions()),
                array_map(static fn(CataloguedPermission $permission): array => [$permission->defaultRoles, $permission->resourceKinds], $catalogue->permissions()),
            ),
        );
    }
}
