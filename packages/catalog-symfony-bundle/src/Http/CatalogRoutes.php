<?php

declare(strict_types=1);

namespace ArchIM\CatalogSymfonyBundle\Http;

/** Names of the routes of Catalog's HTTP API, defined in `config/routes.php`. */
final class CatalogRoutes
{
    public const string PREFIX = '/catalog/v1';
    public const string ENTRY = 'archim_catalog_entry';
}
