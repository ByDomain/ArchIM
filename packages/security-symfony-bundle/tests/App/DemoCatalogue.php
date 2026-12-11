<?php

declare(strict_types=1);

namespace ArchIM\SecuritySymfonyBundle\App;

use ArchIM\SecuritySymfonyBundle\Catalogue\CataloguedPermission;
use ArchIM\SecuritySymfonyBundle\Catalogue\PermissionCatalogue;

final class DemoCatalogue implements PermissionCatalogue
{
    public function module(): string
    {
        return 'demo';
    }

    public function permissions(): array
    {
        return [
            new CataloguedPermission('demo.view', 'See the items', ['viewer', 'editor', 'administrator'], ['item']),
            new CataloguedPermission('demo.change', 'Change the items', ['editor', 'administrator']),
        ];
    }
}
