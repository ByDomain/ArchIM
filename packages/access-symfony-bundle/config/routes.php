<?php

declare(strict_types=1);

use ArchIM\AccessSymfonyBundle\Http\AccessRoutes;
use ArchIM\AccessSymfonyBundle\Http\MeController;
use ArchIM\RuntimeSymfonyBundle\Http\HttpApi;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/*
 * Access's HTTP API, v1 (`api/openapi.yaml` in archim/access-contract), imported by the application:
 *
 *     archim_access:
 *         resource: '@ArchIMAccessBundle/config/routes.php'
 */
return static function (RoutingConfigurator $routes): void {
    $api = $routes->collection('archim_access_')->prefix(AccessRoutes::PREFIX)->defaults(HttpApi::DEFAULTS);

    $api->add('me', '/me')->controller([MeController::class, 'me'])->methods(['GET']);
};
