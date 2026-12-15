<?php

declare(strict_types=1);

namespace ArchIM\OrderingSymfonyBundle;

use ArchIM\Ordering\Infrastructure\OrderingAssembly;
use ArchIM\OrderingSymfonyBundle\Http\OrderingRoutes;
use ArchIM\OrderingSymfonyBundle\Http\OrdersController;
use ArchIM\OrderingSymfonyBundle\Security\OrderingPermissions;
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
 * Ordering in a Symfony kernel (ADR 0024), from its assembly (`OrderingAssembly`): its classes as services, each port
 * with the module's default or the service the application names, its channel of replies to orderers
 * (`Ecotone\OrderingContext`), its migrations and its HTTP API, whose routes the application imports from
 * `@ArchIMOrderingBundle/config/routes.php`. It re-publishes no history: its public events start work in other
 * modules. The kernel's connection, service name, Distributed Bus and the errors of the API as
 * `application/problem+json` come from `ArchIMRuntimeBundle`. Its API is authorised with `ArchIMSecurityBundle`
 * (ADR 0017): its permissions (`Security\OrderingPermissions`, its catalogue, sent to Access at deploy) checked with
 * `#[IsGranted]`, held everywhere; the application puts the `api` firewall over `/ordering/v1`.
 *
 * The processes whose orders Ordering coordinates are the application's: a fulfiller running in the same kernel is
 * registered in the port `OrderServicesLocator`, the policies of the roles of a process in the port
 * `RoleValidationPolicyLocator`. With neither, every process is fulfilled in another deployment, from Ordering's public
 * events, and every role is allowed.
 *
 * ```yaml
 * archim_ordering:
 *     ports:                         # service id of a port => the application's service implementing it
 *         ArchIM\Ordering\Fulfillment\OrderServicesLocator: App\Ordering\Fulfillers
 *         ArchIM\Ordering\RoleValidation\RoleValidationPolicyLocator: App\Ordering\RolePolicies
 * ```
 */
final class ArchIMOrderingBundle extends AbstractBundle
{
    protected string $extensionAlias = 'archim_ordering';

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
            throw new \LogicException(\sprintf('%s authorises Ordering\'s API with the kernel\'s security: enable %s in the kernel', self::class, ArchIMSecurityBundle::class));
        }
        $builder->prependExtensionConfig('ecotone', ['namespaces' => [...new OrderingAssembly()->namespaces(), 'ArchIM\OrderingSymfonyBundle\Ecotone']]);
        $builder->prependExtensionConfig('archim_runtime', ['api_prefixes' => [OrderingRoutes::PREFIX]]);
        if ($builder->hasExtension('doctrine_migrations')) {
            $builder->prependExtensionConfig('doctrine_migrations', ['migrations_paths' => ['ArchIM\OrderingSymfonyBundle\Migrations' => __DIR__ . '/Migrations']]);
        }
    }

    /** @param array{ports: array<string, string>} $config */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $assembly = new OrderingAssembly();
        $ports = $assembly->ports();
        $unknown = array_diff(array_keys($config['ports']), array_keys($ports));
        Assertion::true($unknown === [], \sprintf('archim_ordering.ports: Ordering has no port %s; its ports are %s', implode(', ', $unknown), implode(', ', array_keys($ports))));

        $services = $container->services();
        $services->defaults()
            ->autowire()
            ->bind(ConnectionFactory::class, new Reference(DbalConnectionFactory::class));
        $services->load('ArchIM\Ordering\\', \dirname(new \ReflectionClass(OrderingAssembly::class)->getFileName() ?: '', 2) . '/');

        $services->set(OrderingAssembly::class);
        foreach ($ports as $id => $interface) {
            if (isset($config['ports'][$id])) {
                $services->alias($id, $config['ports'][$id]);
                continue;
            }
            $services->set($id, $interface)
                ->factory([new Reference(OrderingAssembly::class), 'port'])
                ->args([$id, new Reference(DbalConnectionFactory::class)]);
        }

        $services->set(OrderingPermissions::class)->tag(PermissionCatalogue::TAG);
        $services->set(OrdersController::class)->tag('controller.service_arguments');
    }
}
