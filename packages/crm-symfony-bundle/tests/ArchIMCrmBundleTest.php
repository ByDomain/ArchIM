<?php

declare(strict_types=1);

namespace ArchIM\CrmSymfonyBundle;

use ArchIM\Crm\Infrastructure\Config\CrmConfig;
use ArchIM\Crm\Infrastructure\PersonalData\CrmPersonalDataKeys;
use ArchIM\Crm\Infrastructure\PublicEvent\CrmHistory;
use ArchIM\Crm\Infrastructure\ReadModel\DbalCrmQueries;
use ArchIM\Crm\Opportunity\ConfiguredPipeline;
use ArchIM\Crm\Opportunity\EmptyPipeline;
use ArchIM\Crm\Opportunity\Pipeline;
use ArchIM\Crm\Opportunity\PipelineStage;
use ArchIM\Crm\Opportunity\StageName;
use ArchIM\CrmSymfonyBundle\App\CrmKernel;
use ArchIM\CrmSymfonyBundle\App\TwoStages;
use ArchIM\CrmSymfonyBundle\Security\CrmPermissions;
use ArchIM\Messaging\Republication\RepublishableHistories;
use ArchIM\PersonalData\DbalPersonalDataKeys;
use ArchIM\PersonalData\PersonalDataKeys;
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

final class ArchIMCrmBundleTest extends TestCase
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

    /** A customer that configures no stages has none; an application may implement the pipeline itself. */
    #[Test]
    public function the_pipeline_is_the_module_s_default_unless_the_application_names_its_own(): void
    {
        self::assertInstanceOf(EmptyPipeline::class, self::container(new CrmKernel())->get(Pipeline::class));

        $kernel = new CrmKernel(['archim_crm' => ['ports' => [Pipeline::class => 'app.pipeline']]], ['app.pipeline' => TwoStages::class]);

        self::assertInstanceOf(TwoStages::class, self::container($kernel)->get(Pipeline::class));
    }

    #[Test]
    public function the_pipeline_is_written_in_the_configuration_its_stages_in_order(): void
    {
        $kernel = new CrmKernel(['archim_crm' => ['pipeline' => [['name' => 'proposal', 'probability' => 40], ['name' => 'negotiation', 'probability' => 75]]]]);

        self::assertEquals(
            new ConfiguredPipeline([new PipelineStage(StageName::of('proposal'), 40), new PipelineStage(StageName::of('negotiation'), 75)]),
            self::container($kernel)->get(Pipeline::class),
        );
    }

    #[Test]
    public function the_pipeline_is_written_or_implemented_not_both(): void
    {
        $this->expectExceptionMessage(\sprintf('archim_crm: the pipeline is written in pipeline or implemented as the port %s, not both', Pipeline::class));

        new CrmKernel(['archim_crm' => ['pipeline' => [['name' => 'proposal', 'probability' => 40]], 'ports' => [Pipeline::class => 'app.pipeline']]], ['app.pipeline' => TwoStages::class])->boot();
    }

    /** @return iterable<string, array{list<array<string, mixed>>, string}> */
    public static function pipelinesNotOfTheirForm(): iterable
    {
        yield 'a probability over 100' => [[['name' => 'proposal', 'probability' => 101]], 'The value 101 is too big for path "archim_crm.pipeline.0.probability"'];
        yield 'a negative probability' => [[['name' => 'proposal', 'probability' => -1]], 'The value -1 is too small for path "archim_crm.pipeline.0.probability"'];
        yield 'a stage without a probability' => [[['name' => 'proposal']], 'The child config "probability" under "archim_crm.pipeline.0" must be configured'];
        yield 'a stage not a word' => [[['name' => 'Proposal', 'probability' => 40]], '"Proposal" is not a stage'];
        yield 'a stage twice' => [[['name' => 'proposal', 'probability' => 40], ['name' => 'proposal', 'probability' => 50]], 'Stage proposal is in the pipeline twice'];
    }

    /** @param list<array<string, mixed>> $pipeline */
    #[Test]
    #[DataProvider('pipelinesNotOfTheirForm')]
    public function a_pipeline_not_of_its_form_is_refused(array $pipeline, string $refusal): void
    {
        $this->expectExceptionMessage($refusal);

        self::container(new CrmKernel(['archim_crm' => ['pipeline' => $pipeline]]))->get(Pipeline::class);
    }

    /** CRM's keys under its own service id, in its own table: Party's keys in the same kernel are another service. */
    #[Test]
    public function the_keys_of_personal_data_are_crm_s_own(): void
    {
        $container = self::container(new CrmKernel());

        self::assertInstanceOf(DbalPersonalDataKeys::class, $container->get(CrmPersonalDataKeys::SERVICE));
        self::assertFalse($container->has(PersonalDataKeys::class), 'no service another module\'s keys could be mistaken for');
    }

    #[Test]
    public function a_port_the_module_does_not_have_is_refused(): void
    {
        $this->expectExceptionMessage(\sprintf('archim_crm.ports: CRM has no port %s; its ports are %s, %s', DbalCrmQueries::class, Pipeline::class, CrmPersonalDataKeys::SERVICE));

        new CrmKernel(['archim_crm' => ['ports' => [DbalCrmQueries::class => 'app.queries']]])->boot();
    }

    #[Test]
    public function the_kernel_re_publishes_the_module_s_history(): void
    {
        $histories = self::container(new CrmKernel())->get(RepublishableHistories::class);

        self::assertInstanceOf(RepublishableHistories::class, $histories);
        self::assertSame(CrmHistory::republishable()->publicNames, $histories->publicNames());
    }

    #[Test]
    public function ecotone_runs_the_module_s_channels_and_consumes_at_the_kernel_s_service_name(): void
    {
        $kernel = new CrmKernel(['archim_runtime' => ['service_name' => 'master_data']]);
        $kernel->boot();
        $application = new Application($kernel);
        $application->setAutoExit(false);
        $output = new BufferedOutput();

        self::assertSame(0, $application->run(new ArrayInput(['command' => 'ecotone:list']), $output));
        $consumers = $output->fetch();
        foreach ([CrmConfig::PARTY_EVENTS, CrmConfig::PARTY_COMMANDS] as $channel) {
            self::assertStringContainsString($channel, $consumers);
        }
        self::assertStringContainsString('master_data', $consumers);
    }

    #[Test]
    public function the_module_s_catalogue_is_one_of_the_kernel_s(): void
    {
        $catalogue = self::container(new CrmKernel())->get(CrmPermissions::class);

        self::assertInstanceOf(PermissionCatalogue::class, $catalogue);
    }

    #[Test]
    public function the_module_s_api_answers_its_errors_as_problems(): void
    {
        $kernel = new CrmKernel();
        $kernel->boot();

        $response = $kernel->handle(Request::create('/crm/v1/parties/3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b/timeline'));

        self::assertSame(401, $response->getStatusCode(), 'behind the api firewall');
        self::assertSame('application/problem+json', $response->headers->get('Content-Type'));
        self::assertSame('Bearer', $response->headers->get('WWW-Authenticate'));
        self::assertSame(['type' => 'about:blank', 'title' => 'Unauthorized', 'status' => 401], json_decode((string) $response->getContent(), true));
    }

    #[Test]
    public function the_module_needs_the_kernel_s_security(): void
    {
        $builder = new ContainerBuilder(new ParameterBag(['kernel.environment' => 'test', 'kernel.build_dir' => sys_get_temp_dir()]));
        $extension = new ArchIMCrmBundle()->getContainerExtension();
        self::assertInstanceOf(PrependExtensionInterface::class, $extension);
        $builder->registerExtension($extension);

        $this->expectExceptionMessage('enable ArchIM\SecuritySymfonyBundle\ArchIMSecurityBundle in the kernel');

        $extension->prepend($builder);
    }

    private static function container(CrmKernel $kernel): ContainerInterface
    {
        $kernel->boot();
        $container = $kernel->getContainer()->get('test.service_container');
        self::assertInstanceOf(ContainerInterface::class, $container);

        return $container;
    }
}
