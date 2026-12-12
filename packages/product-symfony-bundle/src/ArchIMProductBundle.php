<?php

declare(strict_types=1);

namespace ArchIM\ProductSymfonyBundle;

use ArchIM\Messaging\Republication\RepublishableHistory;
use ArchIM\Product\Infrastructure\ProductAssembly;
use ArchIM\ProductSymfonyBundle\Http\Definitions;
use ArchIM\ProductSymfonyBundle\Http\DefinitionsController;
use ArchIM\ProductSymfonyBundle\Http\DraftsController;
use ArchIM\ProductSymfonyBundle\Http\FeatureValuesController;
use ArchIM\ProductSymfonyBundle\Http\GraphController;
use ArchIM\ProductSymfonyBundle\Http\ProductRoutes;
use ArchIM\ProductSymfonyBundle\Http\PublicationController;
use ArchIM\ProductSymfonyBundle\Http\RelationshipsController;
use ArchIM\ProductSymfonyBundle\Security\ProductPermissions;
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
 * Product in a Symfony kernel (ADR 0024), from its assembly (`ProductAssembly`): its classes as services, each port
 * with Product's default or the service the application names, its channel (`Ecotone\ProductContext`), its migrations,
 * its history to re-publish and its HTTP API, whose routes the application imports from
 * `@ArchIMProductBundle/config/routes.php`. The kernel's connection, service name, Distributed Bus and the errors of
 * the API as `application/problem+json` come from `ArchIMRuntimeBundle`. Its API is authorised with
 * `ArchIMSecurityBundle` (ADR 0017): Product's permissions (`Security\ProductPermissions`, its catalogue, sent to Access
 * at deploy) checked with `#[IsGranted]`, held everywhere; the application puts the `api` firewall over `/product/v1`.
 *
 * ```yaml
 * archim_product:
 *     ports:                         # service id of a port => the application's service implementing it
 *         ArchIM\Product\Relationship\Policy\ProductRelationshipDefiningPolicy: App\Product\RelationshipRules
 * ```
 */
final class ArchIMProductBundle extends AbstractBundle
{
    protected string $extensionAlias = 'archim_product';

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
            throw new \LogicException(\sprintf('%s authorises Product\'s API with the kernel\'s security: enable %s in the kernel', self::class, ArchIMSecurityBundle::class));
        }
        $builder->prependExtensionConfig('ecotone', ['namespaces' => [...new ProductAssembly()->namespaces(), 'ArchIM\ProductSymfonyBundle\Ecotone']]);
        $builder->prependExtensionConfig('archim_runtime', ['api_prefixes' => [ProductRoutes::PREFIX]]);
        if ($builder->hasExtension('doctrine_migrations')) {
            $builder->prependExtensionConfig('doctrine_migrations', ['migrations_paths' => ['ArchIM\ProductSymfonyBundle\Migrations' => __DIR__ . '/Migrations']]);
        }
    }

    /** @param array{ports: array<string, string>} $config */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $assembly = new ProductAssembly();
        $ports = $assembly->ports();
        $unknown = array_diff(array_keys($config['ports']), array_keys($ports));
        Assertion::true($unknown === [], \sprintf('archim_product.ports: Product has no port %s; its ports are %s', implode(', ', $unknown), implode(', ', array_keys($ports))));

        $services = $container->services();
        $services->defaults()
            ->autowire()
            ->bind(ConnectionFactory::class, new Reference(DbalConnectionFactory::class));
        $services->load('ArchIM\Product\\', \dirname(new \ReflectionClass(ProductAssembly::class)->getFileName() ?: '', 2) . '/');

        $services->set(ProductAssembly::class);
        foreach ($ports as $id => $interface) {
            if (isset($config['ports'][$id])) {
                $services->alias($id, $config['ports'][$id]);
                continue;
            }
            $services->set($id, $interface)
                ->factory([new Reference(ProductAssembly::class), 'port'])
                ->args([$id, new Reference(DbalConnectionFactory::class)]);
        }
        $services->set('product.republishable_history', RepublishableHistory::class)
            ->factory([new Reference(ProductAssembly::class), 'republishableHistory'])
            ->tag(ArchIMRuntimeBundle::HISTORY_TAG);

        $services->set(Definitions::class);
        $services->set(ProductPermissions::class)->tag(PermissionCatalogue::TAG);
        foreach ([DefinitionsController::class, DraftsController::class, PublicationController::class, RelationshipsController::class, GraphController::class, FeatureValuesController::class] as $controller) {
            $services->set($controller)->tag('controller.service_arguments');
        }
    }
}
