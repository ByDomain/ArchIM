<?php

declare(strict_types=1);

namespace ArchIM\ProductAttributionSymfonyBundle\Http;

/** Names of the routes of Product attribution's HTTP API, defined in `config/routes.php`. */
final class ProductAttributionRoutes
{
    public const string PREFIX = '/product-attribution/v1';
    public const string LINK = 'archim_product_attribution_link';
}
