<?php

declare(strict_types=1);

use ArchIM\CatalogSymfonyBundle\Http\CatalogRoutes;
use ArchIM\SecuritySymfonyBundle\Http\ApiFirewall;
use ArchIM\SecuritySymfonyBundle\User\Users;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

/*
 * Everything that differs between environments comes from the environment; nothing of an environment is committed.
 *
 * - APP_SECRET: Symfony's secret.
 * - DATABASE_URL: Catalog's database, for example pgsql://user:password@host:5432/archim_catalog.
 * - DATABASE_SERVER_VERSION: its PostgreSQL version, 18 unless given.
 * - AMQP_DSN: the broker, for example amqp://user:password@host:5672/%2f.
 * - CATALOG_ISSUER: the OpenID Connect issuer whose access tokens Catalog's API accepts, as its tokens name it
 *   (`iss`), for example https://id.example.com/realms/archim; its keys are found by discovery.
 * - CATALOG_DISCOVERY: where the issuer's discovery document is fetched, when the processes reach the provider at
 *   another address than the issuer; the issuer unless given.
 * - CATALOG_AUDIENCE: the audience of its tokens, archim-catalog unless given.
 *
 * Every deploy runs, after the migrations, `bin/console archim:security:publish-catalogues`: Catalog's permission
 * catalogue, in the outbox, forwarded to Access by `ecotone:run security.catalogues`. What a caller may do comes from
 * Access's public events, projected by `ecotone:run security.access_events`. Catalog deployed after Access, Party,
 * Product and Product attribution gets their histories re-published by each of them (`archim:republish catalog …` run
 * in their deployments), every public event of theirs it listens to: the commands are in this package's README.
 *
 * What an entry needs in a channel to be complete is the customer's, not the environment's: written per channel in
 * `archim_catalog.completeness` below, none unless written (the bundle's README).
 */
return static function (ContainerConfigurator $container): void {
    $container->parameters()
        ->set('catalog_app.issuer', '%env(CATALOG_ISSUER)%')
        ->set('env(DATABASE_SERVER_VERSION)', '18')
        ->set('env(CATALOG_AUDIENCE)', 'archim-catalog');

    $container->extension('framework', [
        'secret' => '%env(APP_SECRET)%',
        'http_method_override' => false,
        'handle_all_throwables' => true,
        'php_errors' => ['log' => true],
    ]);
    $container->extension('doctrine', [
        'dbal' => ['url' => '%env(DATABASE_URL)%', 'server_version' => '%env(DATABASE_SERVER_VERSION)%'],
    ]);
    $container->extension('doctrine_migrations', []);
    $container->extension('ecotone', ['loadSrcNamespaces' => false]);
    $container->extension('archim_runtime', ['service_name' => 'catalog', 'amqp_dsn' => '%env(AMQP_DSN)%']);
    $container->extension('archim_catalog', []);
    // Catalog's API: the access token is validated with the issuer's keys, found by OpenID Connect
    // discovery; the caller is its account as Access's public events tell it (ADR 0007, ADR 0017).
    $container->extension('security', [
        'providers' => ['archim' => ['id' => Users::class]],
        'firewalls' => [
            'api' => [
                'pattern' => '^' . CatalogRoutes::PREFIX . '/',
                'stateless' => true,
                'provider' => 'archim',
                'entry_point' => ApiFirewall::class,
                'access_denied_handler' => ApiFirewall::class,
                'access_token' => [
                    'token_handler' => ['oidc' => [
                        'audience' => '%env(CATALOG_AUDIENCE)%',
                        'issuers' => ['%env(CATALOG_ISSUER)%'],
                        'algorithms' => ['RS256', 'ES256'],
                        'discovery' => ['base_uri' => ['%env(default:catalog_app.issuer:CATALOG_DISCOVERY)%/']],
                    ]],
                    'failure_handler' => ApiFirewall::class,
                ],
            ],
        ],
        'access_decision_manager' => ['strategy' => 'unanimous'],
        'access_control' => [['path' => '^' . CatalogRoutes::PREFIX . '/', 'roles' => 'IS_AUTHENTICATED']],
    ]);
};
