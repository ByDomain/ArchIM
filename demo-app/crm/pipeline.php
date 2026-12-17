<?php

declare(strict_types=1);

use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

/*
 * The sales pipeline of the demo, as a customer's deployment of CRM writes its own: CRM's image ships none, so that
 * no deployment opens opportunities in stages it never chose. The demo's CRM image (`Dockerfile`) adds it to CRM's.
 * The demo's screens name these stages next to the field of a stage (templates/crm/_stages.html.twig).
 */
return static function (ContainerConfigurator $container): void {
    $container->extension('archim_crm', ['pipeline' => [
        ['name' => 'qualification', 'probability' => 10],
        ['name' => 'proposal', 'probability' => 30],
        ['name' => 'negotiation', 'probability' => 60],
        ['name' => 'commitment', 'probability' => 90],
    ]]);
};
