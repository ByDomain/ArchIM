<?php

declare(strict_types=1);

namespace ArchIM\CrmSymfonyBundle;

use ArchIM\Crm\Infrastructure\CrmAssembly;
use ArchIM\Crm\Infrastructure\PersonalData\CrmPersonalDataKeys;
use ArchIM\CrmSymfonyBundle\Http\ConsentsController;
use ArchIM\CrmSymfonyBundle\Http\CrmRequests;
use ArchIM\CrmSymfonyBundle\Http\CrmRoutes;
use ArchIM\CrmSymfonyBundle\Http\InteractionsController;
use ArchIM\CrmSymfonyBundle\Security\CrmPermissions;
use ArchIM\Messaging\Republication\RepublishableHistory;
use ArchIM\PersonalData\PersonalDataKeys;
use ArchIM\RuntimeSymfonyBundle\ArchIMRuntimeBundle;
use ArchIM\SecuritySymfonyBundle\ArchIMSecurityBundle;
use ArchIM\SecuritySymfonyBundle\Catalogue\PermissionCatalogue;
use Assert\Assertion;
use Enqueue\Dbal\DbalConnectionFactory;
use Interop\Queue\ConnectionFactory;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

/**
 * CRM in a Symfony kernel (ADR 0024), from its assembly (`CrmAssembly`): its classes as services, each port with the
 * module's default or the service the application names, its keys of personal data under its own service id
 * (`crm.personal_data_keys`, so that CRM and Party in one kernel keep their keys apart), its channels receiving Party's
 * public events and forwarding its commands to Party (`Ecotone\CrmContext`), its migrations, its history to re-publish
 * and its HTTP API, whose routes the application imports from `@ArchIMCrmBundle/config/routes.php`. The kernel's
 * connection, service name, Distributed Bus and the errors of the API as `application/problem+json` come from
 * `ArchIMRuntimeBundle`. Its API is authorised with `ArchIMSecurityBundle` (ADR 0017): its permissions
 * (`Security\CrmPermissions`, its catalogue, sent to Access at deploy) checked with `#[IsGranted]`, held everywhere;
 * the application puts the `api` firewall over `/crm/v1`.
 *
 * ```yaml
 * archim_crm:
 *     ports:                         # service id of a port => the application's service implementing it
 *         ArchIM\Crm\Opportunity\Pipeline: App\Crm\SalesPipeline
 * ```
 */
final class ArchIMCrmBundle extends AbstractBundle
{
    protected string $extensionAlias = 'archim_crm';

    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->arrayNode('ports')
                    ->normalizeKeys(false)
                    ->useAttributeAsKey('port')
                    ->scalarPrototype()->cannotBeEmpty()->end()
                ->end()
            ->end();
    }

    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        if (!$builder->hasExtension('archim_security')) {
            throw new \LogicException(\sprintf('%s authorises CRM\'s API with the kernel\'s security: enable %s in the kernel', self::class, ArchIMSecurityBundle::class));
        }
        $builder->prependExtensionConfig('ecotone', ['namespaces' => [...new CrmAssembly()->namespaces(), 'ArchIM\CrmSymfonyBundle\Ecotone']]);
        $builder->prependExtensionConfig('archim_runtime', ['api_prefixes' => [CrmRoutes::PREFIX]]);
        if ($builder->hasExtension('doctrine_migrations')) {
            $builder->prependExtensionConfig('doctrine_migrations', ['migrations_paths' => ['ArchIM\CrmSymfonyBundle\Migrations' => __DIR__ . '/Migrations']]);
        }
    }

    /** @param array{ports: array<string, string>} $config */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $assembly = new CrmAssembly();
        $ports = $assembly->ports();
        $unknown = array_diff(array_keys($config['ports']), array_keys($ports));
        Assertion::true($unknown === [], \sprintf('archim_crm.ports: CRM has no port %s; its ports are %s', implode(', ', $unknown), implode(', ', array_keys($ports))));

        $services = $container->services();
        $services->defaults()
            ->autowire()
            ->bind(ConnectionFactory::class, new Reference(DbalConnectionFactory::class))
            ->bind(PersonalDataKeys::class, new Reference(CrmPersonalDataKeys::SERVICE));
        $services->load('ArchIM\Crm\\', \dirname(new \ReflectionClass(CrmAssembly::class)->getFileName() ?: '', 2) . '/');

        $services->set(CrmAssembly::class);
        foreach ($ports as $id => $interface) {
            if (isset($config['ports'][$id])) {
                $services->alias($id, $config['ports'][$id]);
                continue;
            }
            $services->set($id, $interface)
                ->factory([new Reference(CrmAssembly::class), 'port'])
                ->args([$id, new Reference(DbalConnectionFactory::class)]);
        }
        $services->set('crm.republishable_history', RepublishableHistory::class)
            ->factory([new Reference(CrmAssembly::class), 'republishableHistory'])
            ->tag(ArchIMRuntimeBundle::HISTORY_TAG);

        $services->set(CrmRequests::class);
        $services->set(CrmPermissions::class)->tag(PermissionCatalogue::TAG);
        foreach ([InteractionsController::class, ConsentsController::class] as $controller) {
            $services->set($controller)->tag('controller.service_arguments');
        }
    }
}
