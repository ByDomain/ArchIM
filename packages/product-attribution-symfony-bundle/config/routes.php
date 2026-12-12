<?php

declare(strict_types=1);

use ArchIM\ProductAttributionSymfonyBundle\Http\AttributionController;
use ArchIM\ProductAttributionSymfonyBundle\Http\LinksController;
use ArchIM\ProductAttributionSymfonyBundle\Http\ProductAttributionRoutes;
use ArchIM\RuntimeSymfonyBundle\Http\HttpApi;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/*
 * Product attribution's HTTP API (`/product-attribution/v1`), described by `api/openapi.yaml` of
 * `archim/product-attribution-contract`. The application imports it:
 *
 *     archim_product_attribution:
 *         resource: '@ArchIMProductAttributionBundle/config/routes.php'
 */
return static function (RoutingConfigurator $routes): void {
    $api = $routes->collection('archim_product_attribution_')->prefix(ProductAttributionRoutes::PREFIX)->defaults(HttpApi::DEFAULTS);

    $api->add('link', '/links/{linkId}')->controller([LinksController::class, 'link'])->methods(['GET']);
    $api->add('add_link', '/links/{linkId}')->controller([LinksController::class, 'add'])->methods(['PUT']);
    $api->add('end_link', '/links/{linkId}/end')->controller([LinksController::class, 'end'])->methods(['PUT']);
    $api->add('parties_of_product', '/products/{productId}/parties')->controller([AttributionController::class, 'partiesOfProduct'])->methods(['GET']);
    $api->add('parties_of_components', '/products/{productId}/components/parties')->controller([AttributionController::class, 'partiesOfComponents'])->methods(['GET']);
    $api->add('products_of_party', '/parties/{partyId}/products')->controller([AttributionController::class, 'productsOfParty'])->methods(['GET']);
};
