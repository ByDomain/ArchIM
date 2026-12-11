<?php

declare(strict_types=1);

namespace ArchIM\SecuritySymfonyBundle\Catalogue;

/**
 * A module's permissions, which its bundle provides as a service: autoconfigured with the tag
 * `archim.permission_catalogue`, sent to Access at every deploy by `archim:security:publish-catalogues`.
 */
interface PermissionCatalogue
{
    public const string TAG = 'archim.permission_catalogue';

    /** The module's name, the prefix of each of its permissions. */
    public function module(): string;

    /** @return list<CataloguedPermission> */
    public function permissions(): array;
}
