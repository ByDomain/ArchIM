<?php

declare(strict_types=1);

namespace ArchIM\CatalogSymfonyBundle\Security;

use ArchIM\SecuritySymfonyBundle\Catalogue\CataloguedPermission;
use ArchIM\SecuritySymfonyBundle\Catalogue\PermissionCatalogue;

/**
 * Catalog's permissions, as its catalogue gives them to Access (ADR 0017), each held everywhere: an entry is no
 * resource a grant is scoped to. An editor drafts and revises entries, an administrator publishes and withdraws them.
 */
final class CatalogPermissions implements PermissionCatalogue
{
    public const string MODULE = 'catalog';

    /** Read entries, drafts included, and the offer of a channel. */
    public const string VIEW = 'catalog.view';

    /** Draft entries and revise their content. */
    public const string EDIT = 'catalog.edit';

    /** Publish entries and withdraw them. */
    public const string PUBLISH = 'catalog.publish';

    public function module(): string
    {
        return self::MODULE;
    }

    public function permissions(): array
    {
        return [
            new CataloguedPermission(self::VIEW, 'Read catalog entries, drafts included, and the offer of a channel', ['viewer', 'editor', 'administrator']),
            new CataloguedPermission(self::EDIT, 'Draft catalog entries and revise their content', ['editor', 'administrator']),
            new CataloguedPermission(self::PUBLISH, 'Publish catalog entries and withdraw them', ['administrator']),
        ];
    }
}
