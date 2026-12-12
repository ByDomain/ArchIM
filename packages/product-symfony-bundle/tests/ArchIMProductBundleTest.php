<?php

declare(strict_types=1);

namespace ArchIM\ProductSymfonyBundle;

use ArchIM\Messaging\Republication\RepublishableHistories;
use ArchIM\Product\Infrastructure\PublicEvent\ProductHistory;
use ArchIM\Product\Infrastructure\ReadModel\DbalProductGraph;
use ArchIM\Product\Relationship\Policy\AllPolicies;
use ArchIM\Product\Relationship\Policy\ProductRelationshipDefiningPolicy;
use ArchIM\Product\Relationship\ProductGraph;
use ArchIM\ProductSymfonyBundle\App\AnyRelationship;
use ArchIM\ProductSymfonyBundle\App\ProductKernel;
use ArchIM\ProductSymfonyBundle\Security\ProductPermissions;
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

final class ArchIMProductBundleTest extends TestCase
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
        yield 'relationship policy' => [ProductRelationshipDefiningPolicy::class, AllPolicies::class];
        yield 'graph' => [ProductGraph::class, DbalProductGraph::class];
    }

    #[Test]
    #[DataProvider('ports')]
    public function a_port_has_product_s_default_unless_the_application_names_its_own(string $id, string $default): void
    {
        self::assertSame($default, self::container(new ProductKernel())->get($id)::class);
    }

    #[Test]
    public function the_application_names_its_own_implementation_of_a_port(): void
    {
        $kernel = new ProductKernel(
            ['archim_product' => ['ports' => [ProductRelationshipDefiningPolicy::class => 'app.relationship_rules']]],
            ['app.relationship_rules' => AnyRelationship::class],
        );

        self::assertInstanceOf(AnyRelationship::class, self::container($kernel)->get(ProductRelationshipDefiningPolicy::class));
    }

    #[Test]
    public function a_port_product_does_not_have_is_refused(): void
    {
        $this->expectExceptionMessage(\sprintf(
            'archim_product.ports: Product has no port %s; its ports are %s, %s',
            DbalProductGraph::class,
            ProductRelationshipDefiningPolicy::class,
            ProductGraph::class,
        ));

        new ProductKernel(['archim_product' => ['ports' => [DbalProductGraph::class => 'app.graph']]])->boot();
    }

    #[Test]
    public function the_kernel_re_publishes_product_s_history(): void
    {
        $histories = self::container(new ProductKernel())->get(RepublishableHistories::class);

        self::assertInstanceOf(RepublishableHistories::class, $histories);
        self::assertSame(ProductHistory::republishable()->publicNames, $histories->publicNames());
    }

    #[Test]
    public function ecotone_runs_product_s_channel_and_consumes_at_the_kernel_s_service_name(): void
    {
        $kernel = new ProductKernel(['archim_runtime' => ['service_name' => 'master_data']]);
        $kernel->boot();
        $application = new Application($kernel);
        $application->setAutoExit(false);
        $output = new BufferedOutput();

        self::assertSame(0, $application->run(new ArrayInput(['command' => 'ecotone:list']), $output));
        $consumers = $output->fetch();
        self::assertStringContainsString('product.housekeeping', $consumers);
        self::assertStringContainsString('master_data', $consumers);
    }

    #[Test]
    public function product_s_catalogue_is_one_of_the_kernel_s(): void
    {
        $catalogue = self::container(new ProductKernel())->get(ProductPermissions::class);

        self::assertInstanceOf(PermissionCatalogue::class, $catalogue);
    }

    #[Test]
    public function product_s_api_answers_its_errors_as_problems(): void
    {
        $kernel = new ProductKernel();
        $kernel->boot();

        $response = $kernel->handle(Request::create('/product/v1/definitions'));

        self::assertSame(401, $response->getStatusCode(), 'behind the api firewall');
        self::assertSame('application/problem+json', $response->headers->get('Content-Type'));
        self::assertSame('Bearer', $response->headers->get('WWW-Authenticate'));
        self::assertSame(['type' => 'about:blank', 'title' => 'Unauthorized', 'status' => 401], json_decode((string) $response->getContent(), true));
    }

    #[Test]
    public function product_needs_the_kernel_s_security(): void
    {
        $builder = new ContainerBuilder(new ParameterBag(['kernel.environment' => 'test', 'kernel.build_dir' => sys_get_temp_dir()]));
        $extension = new ArchIMProductBundle()->getContainerExtension();
        self::assertInstanceOf(PrependExtensionInterface::class, $extension);
        $builder->registerExtension($extension);

        $this->expectExceptionMessage('enable ArchIM\SecuritySymfonyBundle\ArchIMSecurityBundle in the kernel');

        $extension->prepend($builder);
    }

    private static function container(ProductKernel $kernel): ContainerInterface
    {
        $kernel->boot();
        $container = $kernel->getContainer()->get('test.service_container');
        self::assertInstanceOf(ContainerInterface::class, $container);

        return $container;
    }
}
