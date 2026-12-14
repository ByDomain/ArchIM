<?php

declare(strict_types=1);

use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

/*
 * The sales pipeline of the smoke test. The pipeline is the customer's: the image ships none, so that no deployment
 * opens opportunities in stages it never chose. The smoke test's image adds this one to CRM's image (`Dockerfile`).
 */
return static function (ContainerConfigurator $container): void {
    $container->extension('archim_crm', ['pipeline' => [
        ['name' => 'qualification', 'probability' => 10],
        ['name' => 'proposal', 'probability' => 30],
        ['name' => 'negotiation', 'probability' => 60],
        ['name' => 'commitment', 'probability' => 90],
    ]]);
};
