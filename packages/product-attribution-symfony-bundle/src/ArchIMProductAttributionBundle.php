<?php

declare(strict_types=1);

namespace ArchIM\ProductAttributionSymfonyBundle;

use ArchIM\Messaging\Republication\RepublishableHistory;
use ArchIM\ProductAttribution\Infrastructure\ProductAttributionAssembly;
use ArchIM\ProductAttributionSymfonyBundle\Http\AttributionController;
use ArchIM\ProductAttributionSymfonyBundle\Http\Links;
use ArchIM\ProductAttributionSymfonyBundle\Http\LinksController;
use ArchIM\ProductAttributionSymfonyBundle\Http\ProductAttributionRoutes;
use ArchIM\ProductAttributionSymfonyBundle\Security\ProductAttributionPermissions;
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
 * Product attribution in a Symfony kernel (ADR 0024), from its assembly (`ProductAttributionAssembly`): its classes as
 * services, each port with the module's default or the service the application names, its channels receiving
 * Product's and Party's public events (`Ecotone\ProductAttributionContext`), its migrations, its history to re-publish
 * and its HTTP API, whose routes the application imports from `@ArchIMProductAttributionBundle/config/routes.php`. The
 * kernel's connection, service name, Distributed Bus and the errors of the API as `application/problem+json` come from
 * `ArchIMRuntimeBundle`. Its API is authorised with `ArchIMSecurityBundle` (ADR 0017): its permissions
 * (`Security\ProductAttributionPermissions`, its catalogue, sent to Access at deploy) checked with `#[IsGranted]`, held
 * everywhere; the application puts the `api` firewall over `/product-attribution/v1`.
 *
 * ```yaml
 * archim_product_attribution:
 *     ports:                         # service id of a port => the application's service implementing it
 *         ArchIM\ProductAttribution\Policy\ProductPartyLinkDefiningPolicy: App\Attribution\LinkRules
 * ```
 */
final class ArchIMProductAttributionBundle extends AbstractBundle
{
    protected string $extensionAlias = 'archim_product_attribution';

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
            throw new \LogicException(\sprintf('%s authorises Product attribution\'s API with the kernel\'s security: enable %s in the kernel', self::class, ArchIMSecurityBundle::class));
        }
        $builder->prependExtensionConfig('ecotone', ['namespaces' => [...new ProductAttributionAssembly()->namespaces(), 'ArchIM\ProductAttributionSymfonyBundle\Ecotone']]);
        $builder->prependExtensionConfig('archim_runtime', ['api_prefixes' => [ProductAttributionRoutes::PREFIX]]);
        if ($builder->hasExtension('doctrine_migrations')) {
            $builder->prependExtensionConfig('doctrine_migrations', ['migrations_paths' => ['ArchIM\ProductAttributionSymfonyBundle\Migrations' => __DIR__ . '/Migrations']]);
        }
    }

    /** @param array{ports: array<string, string>} $config */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $assembly = new ProductAttributionAssembly();
        $ports = $assembly->ports();
        $unknown = array_diff(array_keys($config['ports']), array_keys($ports));
        Assertion::true($unknown === [], \sprintf('archim_product_attribution.ports: Product attribution has no port %s; its ports are %s', implode(', ', $unknown), implode(', ', array_keys($ports))));

        $services = $container->services();
        $services->defaults()
            ->autowire()
            ->bind(ConnectionFactory::class, new Reference(DbalConnectionFactory::class));
        $services->load('ArchIM\ProductAttribution\\', \dirname(new \ReflectionClass(ProductAttributionAssembly::class)->getFileName() ?: '', 2) . '/');

        $services->set(ProductAttributionAssembly::class);
        foreach ($ports as $id => $interface) {
            if (isset($config['ports'][$id])) {
                $services->alias($id, $config['ports'][$id]);
                continue;
            }
            $services->set($id, $interface)
                ->factory([new Reference(ProductAttributionAssembly::class), 'port'])
                ->args([$id, new Reference(DbalConnectionFactory::class)]);
        }
        $services->set('product_attribution.republishable_history', RepublishableHistory::class)
            ->factory([new Reference(ProductAttributionAssembly::class), 'republishableHistory'])
            ->tag(ArchIMRuntimeBundle::HISTORY_TAG);

        $services->set(Links::class);
        $services->set(ProductAttributionPermissions::class)->tag(PermissionCatalogue::TAG);
        foreach ([LinksController::class, AttributionController::class] as $controller) {
            $services->set($controller)->tag('controller.service_arguments');
        }
    }
}
