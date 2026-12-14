<?php

declare(strict_types=1);

namespace ArchIM\CrmSymfonyBundle\Security;

use ArchIM\SecuritySymfonyBundle\Catalogue\CataloguedPermission;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class CrmPermissionsTest extends TestCase
{
    /**
     * A viewer reads, an editor records interactions and consents, an administrator works leads and opportunities and
     * erases a lead's personal data.
     */
    #[Test]
    public function crm_s_permissions_are_held_everywhere_by_the_roles_shipped(): void
    {
        $catalogue = new CrmPermissions();

        self::assertSame('crm', $catalogue->module());
        self::assertSame(
            [
                'crm.view' => [['viewer', 'editor', 'administrator'], []],
                'crm.edit' => [['editor', 'administrator'], []],
                'crm.sell' => [['administrator'], []],
                'crm.erase' => [['administrator'], []],
            ],
            array_combine(
                array_map(static fn(CataloguedPermission $permission): string => $permission->permission, $catalogue->permissions()),
                array_map(static fn(CataloguedPermission $permission): array => [$permission->defaultRoles, $permission->resourceKinds], $catalogue->permissions()),
            ),
        );
    }
}
