<?php

declare(strict_types=1);

namespace ArchIM\CatalogSymfonyBundle;

use ArchIM\Catalog\Completeness\CompletenessRules;
use ArchIM\Catalog\Infrastructure\CatalogAssembly;
use ArchIM\CatalogSymfonyBundle\Completeness\RequirementsOfChannels;
use ArchIM\CatalogSymfonyBundle\Http\CatalogRoutes;
use ArchIM\CatalogSymfonyBundle\Http\CategoriesController;
use ArchIM\CatalogSymfonyBundle\Http\CompletenessController;
use ArchIM\CatalogSymfonyBundle\Http\Entries;
use ArchIM\CatalogSymfonyBundle\Http\EntriesController;
use ArchIM\CatalogSymfonyBundle\Http\OfferController;
use ArchIM\CatalogSymfonyBundle\Http\PublicationController;
use ArchIM\CatalogSymfonyBundle\Security\CatalogPermissions;
use ArchIM\Messaging\Republication\RepublishableHistory;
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
 * Catalog in a Symfony kernel (ADR 0024), from its assembly (`CatalogAssembly`): its classes as services, its port with
 * the module's default or the service the application names, its channels receiving Product's, Product attribution's
 * and Party's public events and its housekeeping (`Ecotone\CatalogContext`), its migrations, its history to
 * re-publish and its HTTP API, whose routes the application imports from `@ArchIMCatalogBundle/config/routes.php`. The
 * kernel's connection, service name, Distributed Bus and the errors of the API as `application/problem+json` come from
 * `ArchIMRuntimeBundle`. Its API is authorised with `ArchIMSecurityBundle` (ADR 0017): its permissions
 * (`Security\CatalogPermissions`, its catalogue, sent to Access at deploy) checked with `#[IsGranted]`, held
 * everywhere; the application puts the `api` firewall over `/catalog/v1`.
 *
 * The requirements of completeness are written per channel in `completeness`, or the application implements them
 * itself as the port `CompletenessRules`; not both. With neither, nothing is required.
 *
 * ```yaml
 * archim_catalog:
 *     completeness:                  # channel => what an entry needs there
 *         web:
 *             locales: [pl-PL, en-GB]   # a text in each
 *             metadata_keys: [ean]      # a value of each
 *             in_category: true         # a place in a category the channel shows
 *             party_roles: [manufacturer]   # a party of each role linked to the product
 *     ports:                         # service id of a port => the application's service implementing it
 *         ArchIM\Catalog\Completeness\CompletenessRules: App\Catalog\ChannelRequirements
 * ```
 */
final class ArchIMCatalogBundle extends AbstractBundle
{
    protected string $extensionAlias = 'archim_catalog';

    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->arrayNode('ports')
                    ->normalizeKeys(false)
                    ->useAttributeAsKey('port')
                    ->scalarPrototype()->cannotBeEmpty()->end()
                ->end()
                ->arrayNode('completeness')
                    ->normalizeKeys(false)
                    ->useAttributeAsKey('channel')
                    ->arrayPrototype()
                        ->children()
                            ->arrayNode('locales')->scalarPrototype()->cannotBeEmpty()->end()->end()
                            ->arrayNode('metadata_keys')->scalarPrototype()->cannotBeEmpty()->end()->end()
                            ->booleanNode('in_category')->defaultFalse()->end()
                            ->arrayNode('party_roles')->scalarPrototype()->cannotBeEmpty()->end()->end()
                        ->end()
                    ->end()
                ->end()
            ->end();
    }

    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        if (!$builder->hasExtension('archim_security')) {
            throw new \LogicException(\sprintf('%s authorises Catalog\'s API with the kernel\'s security: enable %s in the kernel', self::class, ArchIMSecurityBundle::class));
        }
        $builder->prependExtensionConfig('ecotone', ['namespaces' => [...new CatalogAssembly()->namespaces(), 'ArchIM\CatalogSymfonyBundle\Ecotone']]);
        $builder->prependExtensionConfig('archim_runtime', ['api_prefixes' => [CatalogRoutes::PREFIX]]);
        if ($builder->hasExtension('doctrine_migrations')) {
            $builder->prependExtensionConfig('doctrine_migrations', ['migrations_paths' => ['ArchIM\CatalogSymfonyBundle\Migrations' => __DIR__ . '/Migrations']]);
        }
    }

    /** @param array{ports: array<string, string>, completeness: array<string, array{locales: list<string>, metadata_keys: list<string>, in_category: bool, party_roles: list<string>}>} $config */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $assembly = new CatalogAssembly();
        $ports = $assembly->ports();
        $unknown = array_diff(array_keys($config['ports']), array_keys($ports));
        Assertion::true($unknown === [], \sprintf('archim_catalog.ports: Catalog has no port %s; its ports are %s', implode(', ', $unknown), implode(', ', array_keys($ports))));
        Assertion::false($config['completeness'] !== [] && isset($config['ports'][CompletenessRules::class]), \sprintf('archim_catalog: the requirements of completeness are written in completeness or implemented as the port %s, not both', CompletenessRules::class));

        $services = $container->services();
        $services->defaults()
            ->autowire()
            ->bind(ConnectionFactory::class, new Reference(DbalConnectionFactory::class));
        $services->load('ArchIM\Catalog\\', \dirname(new \ReflectionClass(CatalogAssembly::class)->getFileName() ?: '', 2) . '/');

        $services->set(CatalogAssembly::class);
        foreach ($ports as $id => $interface) {
            if (isset($config['ports'][$id])) {
                $services->alias($id, $config['ports'][$id]);
                continue;
            }
            if ($id === CompletenessRules::class && $config['completeness'] !== []) {
                $services->set($id, CompletenessRules::class)
                    ->factory([RequirementsOfChannels::class, 'rules'])
                    ->args([$config['completeness']]);
                continue;
            }
            $services->set($id, $interface)
                ->factory([new Reference(CatalogAssembly::class), 'port'])
                ->args([$id, new Reference(DbalConnectionFactory::class)]);
        }
        $services->set('catalog.republishable_history', RepublishableHistory::class)
            ->factory([new Reference(CatalogAssembly::class), 'republishableHistory'])
            ->tag(ArchIMRuntimeBundle::HISTORY_TAG);

        $services->set(Entries::class);
        $services->set(CatalogPermissions::class)->tag(PermissionCatalogue::TAG);
        foreach ([EntriesController::class, PublicationController::class, OfferController::class, CategoriesController::class, CompletenessController::class] as $controller) {
            $services->set($controller)->tag('controller.service_arguments');
        }
    }
}
