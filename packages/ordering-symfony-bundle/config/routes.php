<?php

declare(strict_types=1);

use ArchIM\OrderingSymfonyBundle\Http\OrderingRoutes;
use ArchIM\OrderingSymfonyBundle\Http\OrdersController;
use ArchIM\RuntimeSymfonyBundle\Http\HttpApi;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/*
 * Ordering's HTTP API (`/ordering/v1`), described by `api/openapi.yaml` of `archim/ordering-contract`. The application
 * imports it:
 *
 *     archim_ordering:
 *         resource: '@ArchIMOrderingBundle/config/routes.php'
 */
return static function (RoutingConfigurator $routes): void {
    $api = $routes->collection('archim_ordering_')->prefix(OrderingRoutes::PREFIX)->defaults(HttpApi::DEFAULTS);

    $api->add('orders', '/orders')->controller([OrdersController::class, 'orders'])->methods(['GET']);
    $api->add('order', '/orders/{orderId}')->controller([OrdersController::class, 'order'])->methods(['GET']);
    $api->add('put_order', '/orders/{orderId}')->controller([OrdersController::class, 'put'])->methods(['PUT']);
    $api->add('line', '/orders/{orderId}/lines/{lineId}')->controller([OrdersController::class, 'line'])->methods(['GET']);
    $api->add('put_line', '/orders/{orderId}/lines/{lineId}')->controller([OrdersController::class, 'putLine'])->methods(['PUT']);
    $api->add('remove_line', '/orders/{orderId}/lines/{lineId}')->controller([OrdersController::class, 'removeLine'])->methods(['DELETE']);
    $api->add('confirm_order', '/orders/{orderId}/confirmation')->controller([OrdersController::class, 'confirm'])->methods(['PUT']);
    $api->add('cancel_order', '/orders/{orderId}/cancellation')->controller([OrdersController::class, 'cancel'])->methods(['PUT']);
};
