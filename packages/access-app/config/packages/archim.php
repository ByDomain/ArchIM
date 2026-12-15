<?php

declare(strict_types=1);

use ArchIM\Access\ProviderDirectory\ProviderDirectories;
use ArchIM\AccessKeycloak\KeycloakDirectories;
use ArchIM\AccessSymfonyBundle\Http\AccessRoutes;
use ArchIM\AccessSymfonyBundle\Security\InvalidAccessToken;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;

/*
 * Everything that differs between environments comes from the environment; nothing of an environment is committed. The
 * container is compiled when the image is built, so these are read where the image runs.
 *
 * - APP_SECRET: Symfony's secret.
 * - DATABASE_URL: Access's database, for example pgsql://user:password@host:5432/archim_access.
 * - DATABASE_SERVER_VERSION: its PostgreSQL version, 18 unless given.
 * - AMQP_DSN: the broker, for example amqp://user:password@host:5672/%2f.
 * - ACCESS_ISSUER: the OpenID Connect issuer Access trusts, as its tokens name it (`iss`), for example
 *   https://id.example.com/realms/archim; its keys are found by discovery.
 * - ACCESS_DISCOVERY: where the issuer's discovery document is fetched, when the processes reach the provider at
 *   another address than the issuer; the issuer unless given.
 * - ACCESS_ACTIVATE_ON_SIGN_IN: whether a subject of that issuer is active at its first sign-in, false unless given.
 * - ACCESS_AUDIENCE: the audience Access's tokens are issued for, archim-access unless given.
 * - ACCESS_KEYCLOAK_URL: where Access reaches the Keycloak of ACCESS_ISSUER to administer its people (invitations,
 *   disabling and enabling, credentials resets), for example http://keycloak:8080; none unless given, for a provider
 *   whose people its operator manages there. Its realm and public URL are those of ACCESS_ISSUER.
 * - ACCESS_KEYCLOAK_CLIENT_ID, ACCESS_KEYCLOAK_CLIENT_SECRET: the confidential client Access signs in with there (a
 *   service account holding realm-management's manage-users and view-users).
 * - ACCESS_ADMINISTRATOR: the subject (`sub`) at ACCESS_ISSUER of the first administrator, whom archim:access:deploy
 *   registers holding the administrator role when it installs Access; required by that command only.
 * - ACCESS_MACHINE_CLIENTS: the machine clients that command registers, as a JSON list of
 *   {"issuer": …, "subject": …, "roles": […], "party": …} (roles held everywhere, party optional); none unless given.
 *
 * Every deploy runs, after the migrations, `bin/console archim:access:deploy`: Access's catalogue and, at the
 * installation only, the first administrator and the machine clients. It fails naming what Access refused (a role no
 * module's catalogue defines yet, a party Access does not know yet); running it again completes the installation.
 * Once installed, the configuration of accounts is not applied again.
 */
return static function (ContainerConfigurator $container): void {
    $container->parameters()
        ->set('access_app.issuer', '%env(ACCESS_ISSUER)%')
        ->set('env(DATABASE_SERVER_VERSION)', '18')
        ->set('env(ACCESS_ACTIVATE_ON_SIGN_IN)', 'false')
        ->set('env(ACCESS_AUDIENCE)', 'archim-access')
        ->set('env(ACCESS_KEYCLOAK_URL)', '')
        ->set('env(ACCESS_KEYCLOAK_CLIENT_ID)', '')
        ->set('env(ACCESS_KEYCLOAK_CLIENT_SECRET)', '')
        ->set('env(ACCESS_MACHINE_CLIENTS)', '[]');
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
        'ports' => [ProviderDirectories::class => 'access_app.provider_directories'],
        'deployment' => [
            'administrators' => [['issuer' => '%env(ACCESS_ISSUER)%', 'subject' => '%env(ACCESS_ADMINISTRATOR)%']],
            'machine_clients' => '%env(json:ACCESS_MACHINE_CLIENTS)%',
        ],
    ]);
    $container->services()->set('access_app.provider_directories', ProviderDirectories::class)
        ->factory([KeycloakDirectories::class, 'configured'])
        ->args([
            new Reference('http_client'),
            '%env(ACCESS_ISSUER)%',
            '%env(ACCESS_KEYCLOAK_URL)%',
            '%env(ACCESS_KEYCLOAK_CLIENT_ID)%',
            '%env(ACCESS_KEYCLOAK_CLIENT_SECRET)%',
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
                        'discovery' => ['base_uri' => ['%env(default:access_app.issuer:ACCESS_DISCOVERY)%/']],
                    ]],
                    'failure_handler' => InvalidAccessToken::class,
                ],
            ],
        ],
    ]);
};
