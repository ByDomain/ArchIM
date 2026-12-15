<?php

declare(strict_types=1);

namespace ArchIM\OrderingSymfonyBundle;

use ArchIM\Messaging\Republication\RepublishableHistories;
use ArchIM\Ordering\Fulfillment\NoLocalFulfillment;
use ArchIM\Ordering\Fulfillment\OrderServicesLocator;
use ArchIM\Ordering\Infrastructure\Config\OrderingConfig;
use ArchIM\Ordering\Infrastructure\ReadModel\DbalOrderQueries;
use ArchIM\Ordering\RoleValidation\AlwaysValidRolePolicy;
use ArchIM\Ordering\RoleValidation\RoleValidationPolicyLocator;
use ArchIM\OrderingSymfonyBundle\App\OrderingKernel;
use ArchIM\OrderingSymfonyBundle\Security\OrderingPermissions;
use ArchIM\SecuritySymfonyBundle\Catalogue\PermissionCatalogue;
use ArchIM\Testing\Kernel\ExceptionHandlers;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBag;
use Symfony\Component\HttpFoundation\Request;

final class ArchIMOrderingBundleTest extends TestCase
{
    private ExceptionHandlers $exceptionHandlers;

    protected function setUp(): void
    {
        $this->exceptionHandlers = ExceptionHandlers::snapshot();
    }

    protected function tearDown(): void
    {
        $this->exceptionHandlers->restore();
    }

    /** No fulfiller runs in the kernel unless the application registers its own, and no process has a role policy. */
    #[Test]
    public function the_ports_are_the_module_s_defaults_unless_the_application_names_its_own(): void
    {
        $container = self::container(new OrderingKernel());
        $fulfillers = $container->get(OrderServicesLocator::class);
        $roles = $container->get(RoleValidationPolicyLocator::class);

        self::assertInstanceOf(OrderServicesLocator::class, $fulfillers);
        self::assertInstanceOf(NoLocalFulfillment::class, $fulfillers->forProcess('service-visit'));
        self::assertInstanceOf(RoleValidationPolicyLocator::class, $roles);
        self::assertInstanceOf(AlwaysValidRolePolicy::class, $roles->forOrderLevel('service-visit'));
        self::assertInstanceOf(AlwaysValidRolePolicy::class, $roles->forOrderLineLevel('service-visit'));

        $container = self::container(new OrderingKernel(
            ['archim_ordering' => ['ports' => [OrderServicesLocator::class => 'app.fulfillers', RoleValidationPolicyLocator::class => 'app.roles']]],
            ['app.fulfillers' => OrderServicesLocator::class, 'app.roles' => RoleValidationPolicyLocator::class],
        ));

        self::assertSame($container->get('app.fulfillers'), $container->get(OrderServicesLocator::class));
        self::assertSame($container->get('app.roles'), $container->get(RoleValidationPolicyLocator::class));
    }

    #[Test]
    public function a_port_the_module_does_not_have_is_refused(): void
    {
        $this->expectExceptionMessage(\sprintf('archim_ordering.ports: Ordering has no port %s; its ports are %s, %s', DbalOrderQueries::class, OrderServicesLocator::class, RoleValidationPolicyLocator::class));

        new OrderingKernel(['archim_ordering' => ['ports' => [DbalOrderQueries::class => 'app.queries']]])->boot();
    }

    /** Ordering's public events start work in other modules: a consumer deployed later gets none of its history. */
    #[Test]
    public function the_kernel_re_publishes_no_history_of_the_module(): void
    {
        $histories = self::container(new OrderingKernel())->get(RepublishableHistories::class);

        self::assertInstanceOf(RepublishableHistories::class, $histories);
        self::assertSame([], $histories->publicNames());
    }

    #[Test]
    public function ecotone_runs_the_module_s_channel_behind_its_outbox_and_consumes_at_the_kernel_s_service_name(): void
    {
        $kernel = new OrderingKernel(['archim_runtime' => ['service_name' => 'sales']]);
        $kernel->boot();
        $application = new Application($kernel);
        $application->setAutoExit(false);
        $output = new BufferedOutput();

        self::assertSame(0, $application->run(new ArrayInput(['command' => 'ecotone:list']), $output));
        $consumers = $output->fetch();
        self::assertMatchesRegularExpression('/\| ' . preg_quote(OrderingConfig::ASYNC_CHANNEL, '/') . '\s+\|/', $consumers);
        self::assertStringContainsString(OrderingConfig::ASYNC_CHANNEL . '_dbal', $consumers);
        self::assertStringContainsString('sales', $consumers);
    }

    #[Test]
    public function the_module_s_catalogue_is_one_of_the_kernel_s(): void
    {
        $catalogue = self::container(new OrderingKernel())->get(OrderingPermissions::class);

        self::assertInstanceOf(PermissionCatalogue::class, $catalogue);
    }

    #[Test]
    public function the_module_s_api_answers_its_errors_as_problems(): void
    {
        $kernel = new OrderingKernel();
        $kernel->boot();

        $response = $kernel->handle(Request::create('/ordering/v1/orders'));

        self::assertSame(401, $response->getStatusCode(), 'behind the api firewall');
        self::assertSame('application/problem+json', $response->headers->get('Content-Type'));
        self::assertSame('Bearer', $response->headers->get('WWW-Authenticate'));
        self::assertSame(['type' => 'about:blank', 'title' => 'Unauthorized', 'status' => 401], json_decode((string) $response->getContent(), true));
    }

    #[Test]
    public function the_module_needs_the_kernel_s_security(): void
    {
        $builder = new ContainerBuilder(new ParameterBag(['kernel.environment' => 'test', 'kernel.build_dir' => sys_get_temp_dir()]));
        $extension = new ArchIMOrderingBundle()->getContainerExtension();
        self::assertInstanceOf(PrependExtensionInterface::class, $extension);
        $builder->registerExtension($extension);

        $this->expectExceptionMessage('enable ArchIM\SecuritySymfonyBundle\ArchIMSecurityBundle in the kernel');

        $extension->prepend($builder);
    }

    private static function container(OrderingKernel $kernel): ContainerInterface
    {
        $kernel->boot();
        $container = $kernel->getContainer()->get('test.service_container');
        self::assertInstanceOf(ContainerInterface::class, $container);

        return $container;
    }
}
