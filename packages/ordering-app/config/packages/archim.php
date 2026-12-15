<?php

declare(strict_types=1);

use ArchIM\OrderingSymfonyBundle\Http\OrderingRoutes;
use ArchIM\SecuritySymfonyBundle\Http\ApiFirewall;
use ArchIM\SecuritySymfonyBundle\User\Users;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

/*
 * Everything that differs between environments comes from the environment; nothing of an environment is committed.
 *
 * - APP_SECRET: Symfony's secret.
 * - DATABASE_URL: Ordering's database, for example pgsql://user:password@host:5432/archim_ordering.
 * - DATABASE_SERVER_VERSION: its PostgreSQL version, 18 unless given.
 * - AMQP_DSN: the broker, for example amqp://user:password@host:5672/%2f.
 * - ORDERING_ISSUER: the OpenID Connect issuer whose access tokens Ordering's API accepts, as its tokens name it
 *   (`iss`), for example https://id.example.com/realms/archim; its keys are found by discovery.
 * - ORDERING_DISCOVERY: where the issuer's discovery document is fetched, when the processes reach the provider at
 *   another address than the issuer; the issuer unless given.
 * - ORDERING_AUDIENCE: the audience of its tokens, archim-ordering unless given.
 *
 * Every deploy runs, after the migrations, `bin/console archim:security:publish-catalogues`: Ordering's permission
 * catalogue, in the outbox, forwarded to Access by `ecotone:run security.catalogues`. What a caller may do comes from
 * Access's public events, projected by `ecotone:run security.access_events`. Ordering deployed after Access gets
 * Access's history re-published (`archim:republish ordering …` run in Access's deployment): the command is in this
 * package's README.
 *
 * No process is fulfilled in this deployment: the fulfiller of every process is a module of another deployment, which
 * learns of the orders from Ordering's public events and reports their progress to the service `ordering` over the
 * Distributed Bus. A customer whose fulfiller runs in this kernel names it as the bundle's port (the bundle's README).
 */
return static function (ContainerConfigurator $container): void {
    $container->parameters()
        ->set('ordering_app.issuer', '%env(ORDERING_ISSUER)%')
        ->set('env(DATABASE_SERVER_VERSION)', '18')
        ->set('env(ORDERING_AUDIENCE)', 'archim-ordering');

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
    $container->extension('archim_runtime', ['service_name' => 'ordering', 'amqp_dsn' => '%env(AMQP_DSN)%']);
    $container->extension('archim_ordering', []);
    // Ordering's API: the access token is validated with the issuer's keys, found by OpenID Connect
    // discovery; the caller is its account as Access's public events tell it (ADR 0007, ADR 0017).
    $container->extension('security', [
        'providers' => ['archim' => ['id' => Users::class]],
        'firewalls' => [
            'api' => [
                'pattern' => '^' . OrderingRoutes::PREFIX . '/',
                'stateless' => true,
                'provider' => 'archim',
                'entry_point' => ApiFirewall::class,
                'access_denied_handler' => ApiFirewall::class,
                'access_token' => [
                    'token_handler' => ['oidc' => [
                        'audience' => '%env(ORDERING_AUDIENCE)%',
                        'issuers' => ['%env(ORDERING_ISSUER)%'],
                        'algorithms' => ['RS256', 'ES256'],
                        'discovery' => ['base_uri' => ['%env(default:ordering_app.issuer:ORDERING_DISCOVERY)%/']],
                    ]],
                    'failure_handler' => ApiFirewall::class,
                ],
            ],
        ],
        'access_decision_manager' => ['strategy' => 'unanimous'],
        'access_control' => [['path' => '^' . OrderingRoutes::PREFIX . '/', 'roles' => 'IS_AUTHENTICATED']],
    ]);
};
