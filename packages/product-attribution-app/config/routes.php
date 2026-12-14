<?php

declare(strict_types=1);

use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

return static function (RoutingConfigurator $routes): void {
    $routes->import('@ArchIMRuntimeBundle/config/routes.php');
    $routes->import('@ArchIMProductAttributionBundle/config/routes.php');
};
