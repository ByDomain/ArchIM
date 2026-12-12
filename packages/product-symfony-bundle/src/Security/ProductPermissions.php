<?php

declare(strict_types=1);

namespace ArchIM\ProductSymfonyBundle\Security;

use ArchIM\SecuritySymfonyBundle\Catalogue\CataloguedPermission;
use ArchIM\SecuritySymfonyBundle\Catalogue\PermissionCatalogue;

/**
 * Product's permissions, as its catalogue gives them to Access (ADR 0017), each held everywhere: a definition is no
 * resource a grant is scoped to. An editor defines drafts, and an administrator publishes them, so that what is
 * offered is decided by someone other than who prepared it until a review is modelled.
 */
final class ProductPermissions implements PermissionCatalogue
{
    public const string MODULE = 'product';

    /** Read definitions: the versions published, the drafts, and what they consist of and relate to. */
    public const string VIEW = 'product.view';

    /** Define and discard drafts of definitions, and relate products to each other. */
    public const string DEFINE = 'product.define';

    /** Publish a draft as the next version of its definition, and withdraw a definition. */
    public const string PUBLISH = 'product.publish';

    public function module(): string
    {
        return self::MODULE;
    }

    public function permissions(): array
    {
        return [
            new CataloguedPermission(self::VIEW, 'Read definitions of products and packages: published versions, drafts and relationships', ['viewer', 'editor', 'administrator']),
            new CataloguedPermission(self::DEFINE, 'Define and discard drafts of definitions, and relate products', ['editor', 'administrator']),
            new CataloguedPermission(self::PUBLISH, 'Publish drafts as versions of definitions, and withdraw definitions', ['administrator']),
        ];
    }
}
