<?php

declare(strict_types=1);

namespace ArchIM\ProductSymfonyBundle\Http;

/** Names of the routes of Product's HTTP API, defined in `config/routes.php`. */
final class ProductRoutes
{
    public const string PREFIX = '/product/v1';
    public const string DRAFT = 'archim_product_draft';
    public const string VERSION = 'archim_product_version';
    public const string RELATIONSHIP = 'archim_product_relationship';
}
