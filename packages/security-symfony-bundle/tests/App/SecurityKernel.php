<?php

declare(strict_types=1);

namespace ArchIM\SecuritySymfonyBundle\App;

use ArchIM\RuntimeSymfonyBundle\ArchIMRuntimeBundle;
use ArchIM\SecuritySymfonyBundle\ArchIMSecurityBundle;
use ArchIM\SecuritySymfonyBundle\Http\ApiFirewall;
use ArchIM\SecuritySymfonyBundle\User\Users;
use ArchIM\Testing\Kernel\InstalledPackagesRoot;
use ArchIM\Testing\Token\TestIssuer;
use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Doctrine\Bundle\MigrationsBundle\DoctrineMigrationsBundle;
use Ecotone\SymfonyBundle\EcotoneSymfonyBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\SecurityBundle\SecurityBundle;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/**
 * An application installing the security bundle for a module of its own, `demo` (`DemoController`, `DemoCatalogue`):
 * the kernel of the bundle's tests, on a database of its own, with the API's firewall as the bundle's documentation
 * configures it, validating the tokens of the test issuer.
 */
final class SecurityKernel extends Kernel
{
    use MicroKernelTrait;

    public const string AUDIENCE = 'archim-demo';

    public const string DATABASE = 'archim_security_test';

    /** Access, as the kernel's tests reach it: never the Access of a running deployment on the same broker. */
    public const string ACCESS_ADDRESS = 'security_test_access';

    private readonly string $instance;

    public function __construct()
    {
        parent::__construct('test', false);
        $this->instance = bin2hex(random_bytes(8));
    }

    public static function databaseDsn(): string
    {
        $dsn = getenv('DATABASE_DSN');
        $dsn = \is_string($dsn) && $dsn !== '' ? $dsn : 'pgsql://archim:archim@localhost:55432/archim_test';

        return preg_replace('~/[^/?]+(\?|$)~', '/' . self::DATABASE . '$1', $dsn, 1) ?? $dsn;
    }

    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new SecurityBundle();
        yield new DoctrineBundle();
        yield new DoctrineMigrationsBundle();
        yield new EcotoneSymfonyBundle();
        yield new ArchIMRuntimeBundle();
        yield new ArchIMSecurityBundle();
    }

    public function getProjectDir(): string
    {
        return InstalledPackagesRoot::in(\dirname(__DIR__, 4) . '/vendor', $this->root(), [__NAMESPACE__ . '\\' => [__DIR__]]);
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
        $container->extension('framework', ['test' => true, 'secret' => 'test', 'http_method_override' => false]);
        $container->extension('doctrine', ['dbal' => ['url' => self::databaseDsn(), 'server_version' => '18']]);
        $container->extension('doctrine_migrations', []);
        $container->extension('ecotone', ['loadSrcNamespaces' => false, 'failFast' => false]);
        $container->extension('archim_runtime', ['service_name' => 'demo', 'amqp_dsn' => getenv('AMQP_DSN') ?: 'amqp://archim:archim@localhost:55672', 'api_prefixes' => [DemoController::PREFIX], 'module_addresses' => ['access' => self::ACCESS_ADDRESS]]);
        $container->extension('security', [
            'providers' => ['archim' => ['id' => Users::class]],
            'firewalls' => ['api' => [
                'pattern' => '^' . DemoController::PREFIX . '/',
                'stateless' => true,
                'provider' => 'archim',
                'entry_point' => ApiFirewall::class,
                'access_denied_handler' => ApiFirewall::class,
                'access_token' => [
                    'token_handler' => ['oidc' => [
                        'audience' => self::AUDIENCE,
                        'issuers' => [TestIssuer::DEFAULT_ISSUER],
                        'algorithms' => ['RS256'],
                        'keyset' => json_encode(new TestIssuer(new NativeClock())->keySet(), \JSON_THROW_ON_ERROR),
                    ]],
                    'failure_handler' => ApiFirewall::class,
                ],
            ]],
            'access_decision_manager' => ['strategy' => 'unanimous'],
            'access_control' => [['path' => '^' . DemoController::PREFIX . '/', 'roles' => 'IS_AUTHENTICATED']],
        ]);
        $services = $container->services();
        $services->set('clock', NativeClock::class);
        $services->set(DemoController::class)->autowire()->tag('controller.service_arguments');
        $services->set(DemoCatalogue::class)->autoconfigure();
    }

    protected function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->add('demo_items', DemoController::PREFIX . '/items')->controller([DemoController::class, 'items'])->methods(['GET']);
        $routes->add('demo_item', DemoController::PREFIX . '/items/{id}')->controller([DemoController::class, 'item'])->methods(['GET']);
    }

    private function root(): string
    {
        static $run = null;
        if ($run === null) {
            $run = sys_get_temp_dir() . '/archim-security-symfony-bundle/' . getmypid() . '-' . bin2hex(random_bytes(4));
            register_shutdown_function(static function () use ($run): void {
                $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($run, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
                foreach (is_dir($run) ? $files : [] as $file) {
                    $file->isDir() && !$file->isLink() ? rmdir($file->getPathname()) : unlink($file->getPathname());
                }
                is_dir($run) && rmdir($run);
            });
        }

        return $run . '/' . $this->instance;
    }
}
