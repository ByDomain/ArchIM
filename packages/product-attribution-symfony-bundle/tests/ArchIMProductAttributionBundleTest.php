<?php

declare(strict_types=1);

namespace ArchIM\ProductAttributionSymfonyBundle;

use ArchIM\Messaging\Republication\RepublishableHistories;
use ArchIM\ProductAttribution\Infrastructure\Config\ProductAttributionConfig;
use ArchIM\ProductAttribution\Infrastructure\PublicEvent\ProductAttributionHistory;
use ArchIM\ProductAttribution\Infrastructure\ReadModel\DbalProductPartyLinkGraph;
use ArchIM\ProductAttribution\Policy\AllLinkPolicies;
use ArchIM\ProductAttribution\Policy\ProductPartyLinkDefiningPolicy;
use ArchIM\ProductAttribution\ProductPartyLinkGraph;
use ArchIM\ProductAttributionSymfonyBundle\App\AnyLink;
use ArchIM\ProductAttributionSymfonyBundle\App\ProductAttributionKernel;
use ArchIM\ProductAttributionSymfonyBundle\Security\ProductAttributionPermissions;
use ArchIM\SecuritySymfonyBundle\Catalogue\PermissionCatalogue;
use ArchIM\Testing\Kernel\ExceptionHandlers;
use PHPUnit\Framework\Attributes\DataProvider;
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

final class ArchIMProductAttributionBundleTest extends TestCase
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

    /** @return iterable<string, array{string, class-string}> */
    public static function ports(): iterable
    {
        yield 'link policy' => [ProductPartyLinkDefiningPolicy::class, AllLinkPolicies::class];
        yield 'graph' => [ProductPartyLinkGraph::class, DbalProductPartyLinkGraph::class];
    }

    #[Test]
    #[DataProvider('ports')]
    public function a_port_has_the_module_s_default_unless_the_application_names_its_own(string $id, string $default): void
    {
        self::assertSame($default, self::container(new ProductAttributionKernel())->get($id)::class);
    }

    #[Test]
    public function the_application_names_its_own_implementation_of_a_port(): void
    {
        $kernel = new ProductAttributionKernel(
            ['archim_product_attribution' => ['ports' => [ProductPartyLinkDefiningPolicy::class => 'app.link_rules']]],
            ['app.link_rules' => AnyLink::class],
        );

        self::assertInstanceOf(AnyLink::class, self::container($kernel)->get(ProductPartyLinkDefiningPolicy::class));
    }

    #[Test]
    public function a_port_the_module_does_not_have_is_refused(): void
    {
        $this->expectExceptionMessage(\sprintf(
            'archim_product_attribution.ports: Product attribution has no port %s; its ports are %s, %s',
            DbalProductPartyLinkGraph::class,
            ProductPartyLinkDefiningPolicy::class,
            ProductPartyLinkGraph::class,
        ));

        new ProductAttributionKernel(['archim_product_attribution' => ['ports' => [DbalProductPartyLinkGraph::class => 'app.graph']]])->boot();
    }

    #[Test]
    public function the_kernel_re_publishes_the_module_s_history(): void
    {
        $histories = self::container(new ProductAttributionKernel())->get(RepublishableHistories::class);

        self::assertInstanceOf(RepublishableHistories::class, $histories);
        self::assertSame(ProductAttributionHistory::republishable()->publicNames, $histories->publicNames());
    }

    #[Test]
    public function ecotone_runs_the_module_s_channels_and_consumes_at_the_kernel_s_service_name(): void
    {
        $kernel = new ProductAttributionKernel(['archim_runtime' => ['service_name' => 'master_data']]);
        $kernel->boot();
        $application = new Application($kernel);
        $application->setAutoExit(false);
        $output = new BufferedOutput();

        self::assertSame(0, $application->run(new ArrayInput(['command' => 'ecotone:list']), $output));
        $consumers = $output->fetch();
        self::assertStringContainsString(ProductAttributionConfig::PRODUCT_EVENTS, $consumers);
        self::assertStringContainsString(ProductAttributionConfig::PARTY_EVENTS, $consumers);
        self::assertStringContainsString('master_data', $consumers);
    }

    #[Test]
    public function the_module_s_catalogue_is_one_of_the_kernel_s(): void
    {
        $catalogue = self::container(new ProductAttributionKernel())->get(ProductAttributionPermissions::class);

        self::assertInstanceOf(PermissionCatalogue::class, $catalogue);
    }

    #[Test]
    public function the_module_s_api_answers_its_errors_as_problems(): void
    {
        $kernel = new ProductAttributionKernel();
        $kernel->boot();

        $response = $kernel->handle(Request::create('/product-attribution/v1/products/pen-p100/parties'));

        self::assertSame(401, $response->getStatusCode(), 'behind the api firewall');
        self::assertSame('application/problem+json', $response->headers->get('Content-Type'));
        self::assertSame('Bearer', $response->headers->get('WWW-Authenticate'));
        self::assertSame(['type' => 'about:blank', 'title' => 'Unauthorized', 'status' => 401], json_decode((string) $response->getContent(), true));
    }

    #[Test]
    public function the_module_needs_the_kernel_s_security(): void
    {
        $builder = new ContainerBuilder(new ParameterBag(['kernel.environment' => 'test', 'kernel.build_dir' => sys_get_temp_dir()]));
        $extension = new ArchIMProductAttributionBundle()->getContainerExtension();
        self::assertInstanceOf(PrependExtensionInterface::class, $extension);
        $builder->registerExtension($extension);

        $this->expectExceptionMessage('enable ArchIM\SecuritySymfonyBundle\ArchIMSecurityBundle in the kernel');

        $extension->prepend($builder);
    }

    private static function container(ProductAttributionKernel $kernel): ContainerInterface
    {
        $kernel->boot();
        $container = $kernel->getContainer()->get('test.service_container');
        self::assertInstanceOf(ContainerInterface::class, $container);

        return $container;
    }
}
