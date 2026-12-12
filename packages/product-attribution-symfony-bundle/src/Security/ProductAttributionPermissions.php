<?php

declare(strict_types=1);

namespace ArchIM\ProductAttributionSymfonyBundle\Security;

use ArchIM\SecuritySymfonyBundle\Catalogue\CataloguedPermission;
use ArchIM\SecuritySymfonyBundle\Catalogue\PermissionCatalogue;

/**
 * Product attribution's permissions, as its catalogue gives them to Access (ADR 0017), each held everywhere: a link is
 * no resource a grant is scoped to. Its module is named `product-attribution`, as Access names modules.
 */
final class ProductAttributionPermissions implements PermissionCatalogue
{
    public const string MODULE = 'product-attribution';

    /** Read the links between products and parties: the parties of a product and its components, the products of a party. */
    public const string VIEW = 'product-attribution.view';

    /** Link a party to a product in a role, and end a link. */
    public const string LINK = 'product-attribution.link';

    public function module(): string
    {
        return self::MODULE;
    }

    public function permissions(): array
    {
        return [
            new CataloguedPermission(self::VIEW, 'Read the parties behind products and their components, and the products of a party', ['viewer', 'editor', 'administrator']),
            new CataloguedPermission(self::LINK, 'Link parties to products in a role, and end such links', ['editor', 'administrator']),
        ];
    }
}
