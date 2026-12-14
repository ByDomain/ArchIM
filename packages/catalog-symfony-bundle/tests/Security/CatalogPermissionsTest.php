<?php

declare(strict_types=1);

namespace ArchIM\CatalogSymfonyBundle\Security;

use ArchIM\SecuritySymfonyBundle\Catalogue\CataloguedPermission;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class CatalogPermissionsTest extends TestCase
{
    /** A viewer reads entries, an editor drafts and revises them, an administrator publishes and withdraws them. */
    #[Test]
    public function catalog_s_permissions_are_held_everywhere_by_the_roles_shipped(): void
    {
        $catalogue = new CatalogPermissions();

        self::assertSame('catalog', $catalogue->module());
        self::assertSame(
            [
                CatalogPermissions::VIEW => [['viewer', 'editor', 'administrator'], []],
                CatalogPermissions::EDIT => [['editor', 'administrator'], []],
                CatalogPermissions::PUBLISH => [['administrator'], []],
            ],
            array_combine(
                array_map(static fn(CataloguedPermission $permission): string => $permission->permission, $catalogue->permissions()),
                array_map(static fn(CataloguedPermission $permission): array => [$permission->defaultRoles, $permission->resourceKinds], $catalogue->permissions()),
            ),
        );
    }
}
