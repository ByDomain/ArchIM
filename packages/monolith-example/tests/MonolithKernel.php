<?php

declare(strict_types=1);

namespace ArchIM\MonolithExample;

use ArchIM\CrmSymfonyBundle\ArchIMCrmBundle;
use ArchIM\CrmSymfonyBundle\Http\CrmRoutes;
use ArchIM\PartySymfonyBundle\ArchIMPartyBundle;
use ArchIM\PartySymfonyBundle\Http\PartyRoutes;
use ArchIM\ProductAttributionSymfonyBundle\ArchIMProductAttributionBundle;
use ArchIM\ProductAttributionSymfonyBundle\Http\ProductAttributionRoutes;
use ArchIM\ProductSymfonyBundle\ArchIMProductBundle;
use ArchIM\ProductSymfonyBundle\Http\ProductRoutes;
use ArchIM\RuntimeSymfonyBundle\ArchIMRuntimeBundle;
use ArchIM\SecuritySymfonyBundle\ArchIMSecurityBundle;
use ArchIM\SecuritySymfonyBundle\Http\ApiFirewall;
use ArchIM\SecuritySymfonyBundle\User\Users;
use ArchIM\Testing\Kernel\InstalledPackagesRoot;
use ArchIM\Testing\Token\TestIssuer;
use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Doctrine\Bundle\MigrationsBundle\DoctrineMigrationsBundle;
use Ecotone\SymfonyBundle\EcotoneSymfonyBundle;
use FriendsOfBehat\SymfonyExtension\Bundle\FriendsOfBehatSymfonyExtensionBundle;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\SecurityBundle\SecurityBundle;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/**
 * ArchIM deployed as a monolith (ADR 0028): one kernel running Party, Product, Product attribution and CRM, as an
 * application installing their bundles would (ADR 0024). One service name, `monolith`, at which each of the four
 * modules is reached over the Distributed Bus (`module_addresses`); one database (`BEHAT_DATABASE_DSN`, by default
 * `DATABASE_DSN` naming the database `archim_monolith_behat`); the broker of the integration tests (`AMQP_DSN`); a
 * firewall per module's API with that module's audience; CRM's pipeline written in its configuration. The modules
 * still tell each other through the broker: Product attribution and CRM learn of Party's and Product's public events
 * only from the kernel's Distributed Bus consumer, and CRM's commands to Party and Party's answers travel through it.
 */
final class MonolithKernel extends Kernel
{
    use MicroKernelTrait;

    public const string SERVICE_NAME = 'monolith';
    public const string DATABASE = 'archim_monolith_behat';

    /** The audience of each module's access tokens, by the prefix of its API. */
    public const array AUDIENCES = [
        PartyRoutes::PREFIX => 'archim-party',
        ProductRoutes::PREFIX => 'archim-product',
        ProductAttributionRoutes::PREFIX => 'archim-product-attribution',
        CrmRoutes::PREFIX => 'archim-crm',
    ];

    /** The stages of the deployment's sales pipeline, written in CRM's configuration. */
    public const array PIPELINE = [['name' => 'qualification', 'probability' => 10], ['name' => 'proposal', 'probability' => 50]];

    public function __construct(string $environment = 'test', bool $debug = false)
    {
        parent::__construct($environment, $debug);
    }

    public static function databaseOfScenarios(): string
    {
        $dsn = getenv('BEHAT_DATABASE_DSN');
        if (\is_string($dsn) && $dsn !== '') {
            return $dsn;
        }
        $dsn = getenv('DATABASE_DSN');
        $dsn = \is_string($dsn) && $dsn !== '' ? $dsn : 'pgsql://archim:archim@localhost:55432/archim_test';

        return preg_replace('~/[^/?]+(\?|$)~', '/' . self::DATABASE . '$1', $dsn, 1) ?? $dsn;
    }

    public static function amqpDsn(): string
    {
        $dsn = getenv('AMQP_DSN');

        return \is_string($dsn) && $dsn !== '' ? $dsn : 'amqp://archim:archim@localhost:55672';
    }

    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new DoctrineBundle();
        yield new DoctrineMigrationsBundle();
        yield new EcotoneSymfonyBundle();
        yield new SecurityBundle();
        yield new ArchIMRuntimeBundle();
        yield new ArchIMSecurityBundle();
        yield new ArchIMPartyBundle();
        yield new ArchIMProductBundle();
        yield new ArchIMProductAttributionBundle();
        yield new ArchIMCrmBundle();
        yield new FriendsOfBehatSymfonyExtensionBundle();
    }

    public function getProjectDir(): string
    {
        return InstalledPackagesRoot::in(\dirname(__DIR__, 3) . '/vendor', $this->root(), [__NAMESPACE__ . '\\' => [__DIR__]]);
    }

    public function getCacheDir(): string
    {
        return $this->root() . '/cache';
    }

    public function getLogDir(): string
    {
        return $this->root() . '/log';
    }

    protected function configureContainer(ContainerConfigurator $container): void
    {
        $keySet = json_encode(new TestIssuer(new NativeClock())->keySet(), \JSON_THROW_ON_ERROR);
        $firewalls = [];
        $accessControl = [];
        foreach (self::AUDIENCES as $prefix => $audience) {
            // party_v1, product_v1, product_attribution_v1, crm_v1
            $firewalls[str_replace(['-', '/'], '_', trim($prefix, '/'))] = [
                'pattern' => '^' . $prefix . '/',
                'stateless' => true,
                'provider' => 'archim',
                'entry_point' => ApiFirewall::class,
                'access_denied_handler' => ApiFirewall::class,
                'access_token' => [
                    'token_handler' => ['oidc' => [
                        'audience' => $audience,
                        'issuers' => [TestIssuer::DEFAULT_ISSUER],
                        'algorithms' => ['RS256'],
                        'keyset' => $keySet,
                    ]],
                    'failure_handler' => ApiFirewall::class,
                ],
            ];
            $accessControl[] = ['path' => '^' . $prefix . '/', 'roles' => 'IS_AUTHENTICATED'];
        }
        $config = [
            'framework' => ['test' => true, 'secret' => 'test', 'http_method_override' => false],
            'doctrine' => ['dbal' => ['url' => self::databaseOfScenarios(), 'server_version' => '18']],
            'doctrine_migrations' => [],
            'ecotone' => ['loadSrcNamespaces' => false, 'failFast' => false],
            'archim_runtime' => [
                'service_name' => self::SERVICE_NAME,
                'amqp_dsn' => self::amqpDsn(),
                'module_addresses' => ['party' => self::SERVICE_NAME, 'product' => self::SERVICE_NAME, 'product_attribution' => self::SERVICE_NAME, 'crm' => self::SERVICE_NAME],
            ],
            'archim_party' => [],
            'archim_product' => [],
            'archim_product_attribution' => [],
            'archim_crm' => ['pipeline' => self::PIPELINE],
            'security' => [
                'providers' => ['archim' => ['id' => Users::class]],
                'firewalls' => $firewalls,
                'access_decision_manager' => ['strategy' => 'unanimous'],
                'access_control' => $accessControl,
            ],
        ];
        foreach ($config as $extension => $values) {
            $container->extension($extension, $values);
        }
        $services = $container->services();
        // The clock the token's claims are checked against (see the bundles' test kernels), and the clock of the
        // modules and of Ecotone, which stands while no process runs (FixedClock)
        $services->set('clock', NativeClock::class);
        $services->set(ClockInterface::class, FixedClock::class);
        $services->set(MonolithContext::class)->autowire()->autoconfigure();
    }

    protected function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->import('@ArchIMRuntimeBundle/config/routes.php');
        $routes->import('@ArchIMPartyBundle/config/routes.php');
        $routes->import('@ArchIMProductBundle/config/routes.php');
        $routes->import('@ArchIMProductAttributionBundle/config/routes.php');
        $routes->import('@ArchIMCrmBundle/config/routes.php');
    }

    /** One directory per run, removed when it ends. */
    private function root(): string
    {
        static $run = null;
        if ($run === null) {
            $run = sys_get_temp_dir() . '/archim-monolith-example/' . getmypid() . '-' . bin2hex(random_bytes(4));
            register_shutdown_function(static function () use ($run): void {
                $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($run, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
                foreach (is_dir($run) ? $files : [] as $file) {
                    $file->isDir() && !$file->isLink() ? rmdir($file->getPathname()) : unlink($file->getPathname());
                }
                is_dir($run) && rmdir($run);
            });
        }

        return $run;
    }
}
