<?php

declare(strict_types=1);

use ArchIM\AccessSymfonyBundle\Http\AccessRoutes;
use ArchIM\AccessSymfonyBundle\Security\InvalidAccessToken;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

/*
 * Everything that differs between environments comes from the environment; nothing of an environment is committed. The
 * container is compiled when the image is built, so these are read where the image runs.
 *
 * - APP_SECRET: Symfony's secret.
 * - DATABASE_URL: Access's database, for example pgsql://user:password@host:5432/archim_access.
 * - DATABASE_SERVER_VERSION: its PostgreSQL version, 18 unless given.
 * - AMQP_DSN: the broker, for example amqp://user:password@host:5672/%2f.
 * - ACCESS_ISSUER: the OpenID Connect issuer Access trusts, as its tokens name it (`iss`), for example
 *   https://id.example.com/realms/archim; its keys are found by discovery at that address.
 * - ACCESS_ACTIVATE_ON_SIGN_IN: whether a subject of that issuer is active at its first sign-in, false unless given.
 * - ACCESS_AUDIENCE: the audience Access's tokens are issued for, archim-access unless given.
 */
return static function (ContainerConfigurator $container): void {
    $container->parameters()
        ->set('env(DATABASE_SERVER_VERSION)', '18')
        ->set('env(ACCESS_ACTIVATE_ON_SIGN_IN)', 'false')
        ->set('env(ACCESS_AUDIENCE)', 'archim-access');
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
    $container->extension('archim_runtime', ['service_name' => 'access', 'amqp_dsn' => '%env(AMQP_DSN)%']);
    $container->extension('archim_access', [
        'trusted_issuers' => [['issuer' => '%env(ACCESS_ISSUER)%', 'activate_on_sign_in' => '%env(bool:ACCESS_ACTIVATE_ON_SIGN_IN)%']],
    ]);
    // Access's API: the access token is validated with the issuer's keys, found by OpenID Connect discovery.
    // One audience as a string and the issuers named: the form every supported security-bundle (7.4 and 8.x) takes.
    $container->extension('security', [
        'firewalls' => [
            'access_api' => [
                'pattern' => '^' . AccessRoutes::PREFIX . '/',
                'stateless' => true,
                'access_token' => [
                    'token_handler' => ['oidc' => [
                        'audience' => '%env(ACCESS_AUDIENCE)%',
                        'issuers' => ['%env(ACCESS_ISSUER)%'],
                        'algorithms' => ['RS256'],
                        'discovery' => ['base_uri' => ['%env(ACCESS_ISSUER)%/']],
                    ]],
                    'failure_handler' => InvalidAccessToken::class,
                ],
            ],
        ],
    ]);
};
