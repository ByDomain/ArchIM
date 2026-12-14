<?php

declare(strict_types=1);

use ArchIM\CrmSymfonyBundle\Http\ConsentsController;
use ArchIM\CrmSymfonyBundle\Http\CrmRoutes;
use ArchIM\CrmSymfonyBundle\Http\InteractionsController;
use ArchIM\CrmSymfonyBundle\Http\LeadsController;
use ArchIM\CrmSymfonyBundle\Http\OpportunitiesController;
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
    $api->add('opportunities', '/opportunities')->controller([OpportunitiesController::class, 'pipeline'])->methods(['GET']);
    $api->add('opportunity', '/opportunities/{opportunityId}')->controller([OpportunitiesController::class, 'opportunity'])->methods(['GET']);
    $api->add('put_opportunity', '/opportunities/{opportunityId}')->controller([OpportunitiesController::class, 'put'])->methods(['PUT']);
    $api->add('win_opportunity', '/opportunities/{opportunityId}/won')->controller([OpportunitiesController::class, 'win'])->methods(['PUT']);
    $api->add('lose_opportunity', '/opportunities/{opportunityId}/lost')->controller([OpportunitiesController::class, 'lose'])->methods(['PUT']);
    $api->add('link_interaction', '/opportunities/{opportunityId}/interactions/{interactionId}')->controller([OpportunitiesController::class, 'link'])->methods(['PUT']);
    $api->add('forecast', '/forecast')->controller([OpportunitiesController::class, 'forecast'])->methods(['GET']);
    $api->add('forecast_accuracy', '/forecast-accuracy')->controller([OpportunitiesController::class, 'forecastAccuracy'])->methods(['GET']);
    $api->add('leads', '/leads')->controller([LeadsController::class, 'leads'])->methods(['GET']);
    $api->add('lead', '/leads/{leadId}')->controller([LeadsController::class, 'lead'])->methods(['GET']);
    $api->add('put_lead', '/leads/{leadId}')->controller([LeadsController::class, 'put'])->methods(['PUT']);
    $api->add('qualify_lead', '/leads/{leadId}/qualification')->controller([LeadsController::class, 'qualify'])->methods(['PUT']);
    $api->add('disqualify_lead', '/leads/{leadId}/disqualification')->controller([LeadsController::class, 'disqualify'])->methods(['PUT']);
    $api->add('convert_lead', '/leads/{leadId}/conversion')->controller([LeadsController::class, 'convert'])->methods(['POST']);
    $api->add('erase_lead_personal_data', '/leads/{leadId}/personal-data')->controller([LeadsController::class, 'erase'])->methods(['DELETE']);
};
