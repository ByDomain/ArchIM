<?php

declare(strict_types=1);

use ArchIM\PartySymfonyBundle\Http\PartyRoutes;
use ArchIM\SecuritySymfonyBundle\Http\ApiFirewall;
use ArchIM\SecuritySymfonyBundle\User\Users;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

/*
 * Everything that differs between environments comes from the environment; nothing of an environment is committed.
 *
 * - APP_SECRET: Symfony's secret.
 * - DATABASE_URL: Party's database, for example pgsql://user:password@host:5432/archim_party.
 * - DATABASE_SERVER_VERSION: its PostgreSQL version, 18 unless given.
 * - AMQP_DSN: the broker, for example amqp://user:password@host:5672/%2f.
 * - PARTY_ISSUER: the OpenID Connect issuer whose access tokens Party's API accepts, as its tokens name it (`iss`), for
 *   example https://id.example.com/realms/archim; its keys are found by discovery.
 * - PARTY_DISCOVERY: where the issuer's discovery document is fetched, when the processes reach the provider at another
 *   address than the issuer; the issuer unless given.
 * - PARTY_AUDIENCE: the audience Party's tokens are issued for, archim-party unless given.
 *
 * Every deploy runs, after the migrations, `bin/console archim:security:publish-catalogues`: Party's permission
 * catalogue, in the outbox, forwarded to Access by `ecotone:run security.catalogues`. What a caller may do comes from
 * Access's public events, projected by `ecotone:run security.access_events`; Party deployed after Access gets their
 * history re-published by Access (`archim:republish party public.access.…` run in Access's deployment).
 */
return static function (ContainerConfigurator $container): void {
    $container->parameters()
        ->set('party_app.issuer', '%env(PARTY_ISSUER)%')
        ->set('env(DATABASE_SERVER_VERSION)', '18')
        ->set('env(PARTY_AUDIENCE)', 'archim-party');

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
    $container->extension('archim_runtime', ['service_name' => 'party', 'amqp_dsn' => '%env(AMQP_DSN)%']);
    $container->extension('archim_party', []);
    // Party's API: the access token is validated with the issuer's keys, found by OpenID Connect discovery; the caller
    // is its account as Access's public events tell it (ADR 0007, ADR 0017).
    $container->extension('security', [
        'providers' => ['archim' => ['id' => Users::class]],
        'firewalls' => [
            'api' => [
                'pattern' => '^' . PartyRoutes::PREFIX . '/',
                'stateless' => true,
                'provider' => 'archim',
                'entry_point' => ApiFirewall::class,
                'access_denied_handler' => ApiFirewall::class,
                'access_token' => [
                    'token_handler' => ['oidc' => [
                        'audience' => '%env(PARTY_AUDIENCE)%',
                        'issuers' => ['%env(PARTY_ISSUER)%'],
                        'algorithms' => ['RS256', 'ES256'],
                        'discovery' => ['base_uri' => ['%env(default:party_app.issuer:PARTY_DISCOVERY)%/']],
                    ]],
                    'failure_handler' => ApiFirewall::class,
                ],
            ],
        ],
        'access_decision_manager' => ['strategy' => 'unanimous'],
        'access_control' => [['path' => '^' . PartyRoutes::PREFIX . '/', 'roles' => 'IS_AUTHENTICATED']],
    ]);
};
