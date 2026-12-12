<?php

declare(strict_types=1);

use ArchIM\ProductSymfonyBundle\Http\DefinitionsController;
use ArchIM\ProductSymfonyBundle\Http\DraftsController;
use ArchIM\ProductSymfonyBundle\Http\ProductRoutes;
use ArchIM\ProductSymfonyBundle\Http\PublicationController;
use ArchIM\RuntimeSymfonyBundle\Http\HttpApi;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/*
 * Product's HTTP API (`/product/v1`), described by `api/openapi.yaml` of `archim/product-contract`. The application
 * imports it:
 *
 *     archim_product:
 *         resource: '@ArchIMProductBundle/config/routes.php'
 */
return static function (RoutingConfigurator $routes): void {
    $api = $routes->collection('archim_product_')->prefix(ProductRoutes::PREFIX)->defaults(HttpApi::DEFAULTS);

    $api->add('definitions', '/definitions')->controller([DefinitionsController::class, 'search'])->methods(['GET']);
    $api->add('definition', '/definitions/{productId}')->controller([DefinitionsController::class, 'definition'])->methods(['GET']);
    $api->add('versions', '/definitions/{productId}/versions')->controller([DefinitionsController::class, 'versions'])->methods(['GET']);
    $api->add('publish', '/definitions/{productId}/versions')->controller([PublicationController::class, 'publish'])->methods(['POST']);
    $api->add('version', '/definitions/{productId}/versions/{versionNumber}')
        ->controller([DefinitionsController::class, 'version'])
        ->methods(['GET'])
        ->requirements(['versionNumber' => '[1-9][0-9]{0,8}']);
    $api->add('draft', '/definitions/{productId}/draft')->controller([DraftsController::class, 'draft'])->methods(['GET']);
    $api->add('define_draft', '/definitions/{productId}/draft')->controller([DraftsController::class, 'define'])->methods(['PUT']);
    $api->add('discard_draft', '/definitions/{productId}/draft')->controller([DraftsController::class, 'discard'])->methods(['DELETE']);
    $api->add('withdraw', '/definitions/{productId}/withdrawal')->controller([PublicationController::class, 'withdraw'])->methods(['PUT']);
};
