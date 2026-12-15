<?php

declare(strict_types=1);

use ArchIM\CrmSymfonyBundle\Http\CrmRoutes;
use ArchIM\SecuritySymfonyBundle\Http\ApiFirewall;
use ArchIM\SecuritySymfonyBundle\User\Users;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

/*
 * Everything that differs between environments comes from the environment; nothing of an environment is committed.
 *
 * - APP_SECRET: Symfony's secret.
 * - DATABASE_URL: CRM's database, for example pgsql://user:password@host:5432/archim_crm.
 * - DATABASE_SERVER_VERSION: its PostgreSQL version, 18 unless given.
 * - AMQP_DSN: the broker, for example amqp://user:password@host:5672/%2f.
 * - CRM_ISSUER: the OpenID Connect issuer whose access tokens CRM's API accepts, as its tokens name it
 *   (`iss`), for example https://id.example.com/realms/archim; its keys are found by discovery.
 * - CRM_DISCOVERY: where the issuer's discovery document is fetched, when the processes reach the provider at another
 *   address than the issuer; the issuer unless given.
 * - CRM_AUDIENCE: the audience of its tokens, archim-crm unless given.
 *
 * Every deploy runs, after the migrations, `bin/console archim:security:publish-catalogues`: CRM's permission
 * catalogue, in the outbox, forwarded to Access by `ecotone:run security.catalogues`. What a caller may do comes from
 * Access's public events, projected by `ecotone:run security.access_events`. CRM deployed after Access and Party gets
 * their histories re-published by each of them (`archim:republish crm …` run in their deployments), every public
 * event of theirs it listens to: the commands are in this package's README. CRM's commands to Party go to the service
 * `party` over the Distributed Bus, and Party answers to the service `crm`.
 *
 * The sales pipeline is the customer's, not the environment's: its stages written in order in `archim_crm.pipeline`
 * below, each with the probability of winning from it (the bundle's README); none unless written, and without one no
 * opportunity opens.
 */
return static function (ContainerConfigurator $container): void {
    $container->parameters()
        ->set('crm_app.issuer', '%env(CRM_ISSUER)%')
        ->set('env(DATABASE_SERVER_VERSION)', '18')
        ->set('env(CRM_AUDIENCE)', 'archim-crm');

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
    $container->extension('archim_runtime', ['service_name' => 'crm', 'amqp_dsn' => '%env(AMQP_DSN)%']);
    $container->extension('archim_crm', []);
    // CRM's API: the access token is validated with the issuer's keys, found by OpenID Connect
    // discovery; the caller is its account as Access's public events tell it (ADR 0007, ADR 0017).
    $container->extension('security', [
        'providers' => ['archim' => ['id' => Users::class]],
        'firewalls' => [
            'api' => [
                'pattern' => '^' . CrmRoutes::PREFIX . '/',
                'stateless' => true,
                'provider' => 'archim',
                'entry_point' => ApiFirewall::class,
                'access_denied_handler' => ApiFirewall::class,
                'access_token' => [
                    'token_handler' => ['oidc' => [
                        'audience' => '%env(CRM_AUDIENCE)%',
                        'issuers' => ['%env(CRM_ISSUER)%'],
                        'algorithms' => ['RS256', 'ES256'],
                        'discovery' => ['base_uri' => ['%env(default:crm_app.issuer:CRM_DISCOVERY)%/']],
                    ]],
                    'failure_handler' => ApiFirewall::class,
                ],
            ],
        ],
        'access_decision_manager' => ['strategy' => 'unanimous'],
        'access_control' => [['path' => '^' . CrmRoutes::PREFIX . '/', 'roles' => 'IS_AUTHENTICATED']],
    ]);
};
