<?php

declare(strict_types=1);

namespace ArchIM\ProductAttributionSymfonyBundle\Security;

use ArchIM\SecuritySymfonyBundle\Catalogue\CataloguedPermission;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ProductAttributionPermissionsTest extends TestCase
{
    /** A viewer reads links, an editor or an administrator links; every permission is held everywhere. */
    #[Test]
    public function product_attribution_s_permissions_are_held_everywhere_by_the_roles_shipped(): void
    {
        $catalogue = new ProductAttributionPermissions();

        self::assertSame('product-attribution', $catalogue->module());
        self::assertSame(
            [
                ProductAttributionPermissions::VIEW => [['viewer', 'editor', 'administrator'], []],
                ProductAttributionPermissions::LINK => [['editor', 'administrator'], []],
            ],
            array_combine(
                array_map(static fn(CataloguedPermission $permission): string => $permission->permission, $catalogue->permissions()),
                array_map(static fn(CataloguedPermission $permission): array => [$permission->defaultRoles, $permission->resourceKinds], $catalogue->permissions()),
            ),
        );
    }
}
