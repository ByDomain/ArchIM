<?php

declare(strict_types=1);

use ArchIM\CrmSymfonyBundle\Http\ConsentsController;
use ArchIM\CrmSymfonyBundle\Http\CrmRoutes;
use ArchIM\CrmSymfonyBundle\Http\InteractionsController;
use ArchIM\RuntimeSymfonyBundle\Http\HttpApi;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/*
 * CRM's HTTP API (`/crm/v1`), described by `api/openapi.yaml` of `archim/crm-contract`. The application imports it:
 *
 *     archim_crm:
 *         resource: '@ArchIMCrmBundle/config/routes.php'
 */
return static function (RoutingConfigurator $routes): void {
    $api = $routes->collection('archim_crm_')->prefix(CrmRoutes::PREFIX)->defaults(HttpApi::DEFAULTS);

    $api->add('interaction', '/interactions/{interactionId}')->controller([InteractionsController::class, 'interaction'])->methods(['GET']);
    $api->add('put_interaction', '/interactions/{interactionId}')->controller([InteractionsController::class, 'put'])->methods(['PUT']);
    $api->add('retract_interaction', '/interactions/{interactionId}')->controller([InteractionsController::class, 'retract'])->methods(['DELETE']);
    $api->add('timeline', '/parties/{partyId}/timeline')->controller([InteractionsController::class, 'timeline'])->methods(['GET']);
    $api->add('consents', '/consents/{personId}')->controller([ConsentsController::class, 'consents'])->methods(['GET']);
    $api->add('consent', '/consents/{personId}/{purpose}/{channel}')->controller([ConsentsController::class, 'inForce'])->methods(['GET']);
    $api->add('give_consent', '/consents/{personId}/{purpose}/{channel}')->controller([ConsentsController::class, 'give'])->methods(['PUT']);
    $api->add('withdraw_consent', '/consents/{personId}/{purpose}/{channel}')->controller([ConsentsController::class, 'withdraw'])->methods(['DELETE']);
};
