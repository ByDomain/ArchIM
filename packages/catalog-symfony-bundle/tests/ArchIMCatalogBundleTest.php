<?php

declare(strict_types=1);

namespace ArchIM\CatalogSymfonyBundle;

use ArchIM\Catalog\Completeness\CompletenessRules;
use ArchIM\Catalog\Completeness\ConfiguredCompletenessRules;
use ArchIM\Catalog\Infrastructure\Config\CatalogConfig;
use ArchIM\Catalog\Infrastructure\PublicEvent\CatalogHistory;
use ArchIM\Catalog\Infrastructure\ReadModel\DbalCatalogQueries;
use ArchIM\CatalogSymfonyBundle\App\CatalogKernel;
use ArchIM\CatalogSymfonyBundle\App\TextsInPolish;
use ArchIM\CatalogSymfonyBundle\Security\CatalogPermissions;
use ArchIM\Messaging\Republication\RepublishableHistories;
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

final class ArchIMCatalogBundleTest extends TestCase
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

    /** A customer that configures no requirements has none. */
    #[Test]
    public function the_requirements_of_completeness_are_the_module_s_default_unless_the_application_names_its_own(): void
    {
        self::assertEquals(new ConfiguredCompletenessRules(), self::container(new CatalogKernel())->get(CompletenessRules::class));

        $kernel = new CatalogKernel(['archim_catalog' => ['ports' => [CompletenessRules::class => 'app.completeness']]], ['app.completeness' => TextsInPolish::class]);

        self::assertInstanceOf(TextsInPolish::class, self::container($kernel)->get(CompletenessRules::class));
    }

    #[Test]
    public function a_port_the_module_does_not_have_is_refused(): void
    {
        $this->expectExceptionMessage(\sprintf('archim_catalog.ports: Catalog has no port %s; its ports are %s', DbalCatalogQueries::class, CompletenessRules::class));

        new CatalogKernel(['archim_catalog' => ['ports' => [DbalCatalogQueries::class => 'app.queries']]])->boot();
    }

    #[Test]
    public function the_kernel_re_publishes_the_module_s_history(): void
    {
        $histories = self::container(new CatalogKernel())->get(RepublishableHistories::class);

        self::assertInstanceOf(RepublishableHistories::class, $histories);
        self::assertSame(CatalogHistory::republishable()->publicNames, $histories->publicNames());
    }

    #[Test]
    public function ecotone_runs_the_module_s_channels_and_consumes_at_the_kernel_s_service_name(): void
    {
        $kernel = new CatalogKernel(['archim_runtime' => ['service_name' => 'master_data']]);
        $kernel->boot();
        $application = new Application($kernel);
        $application->setAutoExit(false);
        $output = new BufferedOutput();

        self::assertSame(0, $application->run(new ArrayInput(['command' => 'ecotone:list']), $output));
        $consumers = $output->fetch();
        foreach ([CatalogConfig::PRODUCT_EVENTS, CatalogConfig::PRODUCT_ATTRIBUTION_EVENTS, CatalogConfig::PARTY_EVENTS, CatalogConfig::HOUSEKEEPING] as $channel) {
            self::assertStringContainsString($channel, $consumers);
        }
        self::assertStringContainsString('master_data', $consumers);
    }

    #[Test]
    public function the_module_s_catalogue_is_one_of_the_kernel_s(): void
    {
        $catalogue = self::container(new CatalogKernel())->get(CatalogPermissions::class);

        self::assertInstanceOf(PermissionCatalogue::class, $catalogue);
    }

    #[Test]
    public function the_module_s_api_answers_its_errors_as_problems(): void
    {
        $kernel = new CatalogKernel();
        $kernel->boot();

        $response = $kernel->handle(Request::create('/catalog/v1/products/pen-p100/entries'));

        self::assertSame(401, $response->getStatusCode(), 'behind the api firewall');
        self::assertSame('application/problem+json', $response->headers->get('Content-Type'));
        self::assertSame('Bearer', $response->headers->get('WWW-Authenticate'));
        self::assertSame(['type' => 'about:blank', 'title' => 'Unauthorized', 'status' => 401], json_decode((string) $response->getContent(), true));
    }

    #[Test]
    public function the_module_needs_the_kernel_s_security(): void
    {
        $builder = new ContainerBuilder(new ParameterBag(['kernel.environment' => 'test', 'kernel.build_dir' => sys_get_temp_dir()]));
        $extension = new ArchIMCatalogBundle()->getContainerExtension();
        self::assertInstanceOf(PrependExtensionInterface::class, $extension);
        $builder->registerExtension($extension);

        $this->expectExceptionMessage('enable ArchIM\SecuritySymfonyBundle\ArchIMSecurityBundle in the kernel');

        $extension->prepend($builder);
    }

    private static function container(CatalogKernel $kernel): ContainerInterface
    {
        $kernel->boot();
        $container = $kernel->getContainer()->get('test.service_container');
        self::assertInstanceOf(ContainerInterface::class, $container);

        return $container;
    }
}
