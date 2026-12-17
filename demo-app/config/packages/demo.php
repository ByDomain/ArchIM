<?php

declare(strict_types=1);

use ArchIM\DemoApp\Modules\Modules;
use ArchIM\DemoApp\SignIn\OpenIdConnectProvider;
use ArchIM\DemoApp\SignIn\SignedInPeople;
use ArchIM\DemoApp\SignIn\SignInAuthenticator;
use KnpU\OAuth2ClientBundle\Client\OAuth2PKCEClient;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

/*
 * Everything that differs between environments comes from the environment; nothing of an environment is committed.
 *
 * - APP_SECRET: Symfony's secret, which also signs the session.
 * - DEMO_DISCOVERY: where the provider's discovery document is read: its issuer, or the address at which the demo
 *   reaches it when the browser reaches it at another (the endpoint of authorisation is then the browser's, those of
 *   the tokens the demo's, as the provider names them), for example https://id.example.com/realms/archim.
 * - DEMO_CLIENT_ID, DEMO_CLIENT_SECRET: the confidential client the demo signs people in as (authorization code with
 *   PKCE), archim-demo unless given; it asks for tokens with the audiences of every module the demo calls.
 * - DEMO_ACCESS_URL: where the demo reaches Access's API, for example http://access-api:8080.
 * - DEMO_PARTY_URL: where it reaches Party's, for example http://party-api:8080.
 * - DEMO_PRODUCT_URL: where it reaches Product's, for example http://product-api:8080.
 * - DEMO_CATALOG_URL: where it reaches Catalog's, for example http://catalog-api:8080.
 * - DEMO_CRM_URL: where it reaches CRM's, for example http://crm-api:8080.
 * - DEMO_TIME_ZONE: the time zone the pages show moments in and the forms take them in, UTC unless given, for example Europe/Warsaw.
 *
 * The provider sends the browser back to /sign-in/callback and, after signing out, to /, at the address the browser
 * reached the demo at: both are registered with the client.
 */
return static function (ContainerConfigurator $container): void {
    $container->parameters()->set('env(DEMO_CLIENT_ID)', 'archim-demo');

    $container->extension('framework', [
        'secret' => '%env(APP_SECRET)%',
        'http_method_override' => false,
        'handle_all_throwables' => true,
        'php_errors' => ['log' => true],
        'session' => ['handler_id' => null, 'cookie_secure' => 'auto', 'cookie_samesite' => 'lax'],
        // signing out takes a token of the session, so that no other page signs the person out (at the provider too)
        'csrf_protection' => true,
    ]);
    $container->parameters()->set('env(DEMO_TIME_ZONE)', 'UTC');
    // the modules give every moment in UTC; the pages show them in the time zone of the people using the demo
    $container->extension('twig', [
        'default_path' => '%kernel.project_dir%/templates',
        'strict_variables' => true,
        'date' => ['timezone' => '%env(DEMO_TIME_ZONE)%'],
    ]);
    $container->extension('knpu_oauth2_client', [
        'clients' => [
            'provider' => [
                'type' => 'generic',
                'provider_class' => OpenIdConnectProvider::class,
                'client_class' => OAuth2PKCEClient::class,
                'client_id' => '%env(DEMO_CLIENT_ID)%',
                'client_secret' => '%env(DEMO_CLIENT_SECRET)%',
                'redirect_route' => 'sign_in_callback',
                'redirect_params' => [],
                'provider_options' => ['discovery' => '%env(DEMO_DISCOVERY)%'],
            ],
        ],
    ]);
    $container->extension('security', [
        'providers' => ['people' => ['id' => SignedInPeople::class]],
        'firewalls' => [
            'assets' => ['pattern' => '^/(health$|favicon\.ico$)', 'security' => false],
            'demo' => [
                'lazy' => true,
                'provider' => 'people',
                'custom_authenticators' => [SignInAuthenticator::class],
                'entry_point' => SignInAuthenticator::class,
                'logout' => ['path' => 'sign_out', 'enable_csrf' => true],
            ],
        ],
        'access_control' => [
            ['path' => '^/sign-in', 'roles' => 'PUBLIC_ACCESS'],
            ['path' => '^/', 'roles' => 'ROLE_USER'],
        ],
    ]);

    $services = $container->services();
    $services->defaults()->autowire()->autoconfigure()->bind('string $timeZone', '%env(DEMO_TIME_ZONE)%');
    $services->load('ArchIM\\DemoApp\\', '../../src/')->exclude('../../src/Kernel.php');
    $services->load('ArchIM\\DemoApp\\Http\\', '../../src/Http/')->tag('controller.service_arguments');
    $services->set(Modules::class)->arg('$addresses', ['access' => '%env(DEMO_ACCESS_URL)%', 'party' => '%env(DEMO_PARTY_URL)%', 'product' => '%env(DEMO_PRODUCT_URL)%', 'catalog' => '%env(DEMO_CATALOG_URL)%', 'crm' => '%env(DEMO_CRM_URL)%']);
};
