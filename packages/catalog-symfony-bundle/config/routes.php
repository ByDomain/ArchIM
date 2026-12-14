<?php

declare(strict_types=1);

use ArchIM\CatalogSymfonyBundle\Http\CatalogRoutes;
use ArchIM\CatalogSymfonyBundle\Http\EntriesController;
use ArchIM\CatalogSymfonyBundle\Http\OfferController;
use ArchIM\CatalogSymfonyBundle\Http\PublicationController;
use ArchIM\RuntimeSymfonyBundle\Http\HttpApi;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/*
 * Catalog's HTTP API (`/catalog/v1`), described by `api/openapi.yaml` of `archim/catalog-contract`. The application
 * imports it:
 *
 *     archim_catalog:
 *         resource: '@ArchIMCatalogBundle/config/routes.php'
 */
return static function (RoutingConfigurator $routes): void {
    $api = $routes->collection('archim_catalog_')->prefix(CatalogRoutes::PREFIX)->defaults(HttpApi::DEFAULTS);

    $api->add('entry', '/entries/{entryId}')->controller([EntriesController::class, 'entry'])->methods(['GET']);
    $api->add('put_entry', '/entries/{entryId}')->controller([EntriesController::class, 'put'])->methods(['PUT']);
    $api->add('publish', '/entries/{entryId}/publication')->controller([PublicationController::class, 'publish'])->methods(['PUT']);
    $api->add('withdraw', '/entries/{entryId}/withdrawal')->controller([PublicationController::class, 'withdraw'])->methods(['PUT']);
    $api->add('entries_of_product', '/products/{productId}/entries')->controller([EntriesController::class, 'ofProduct'])->methods(['GET']);
    $api->add('offer', '/offer')->controller([OfferController::class, 'offer'])->methods(['GET']);
};
