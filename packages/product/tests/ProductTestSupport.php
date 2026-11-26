<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product;

use ByDomain\ArchIM\Product\Fixtures\InMemoryProductGraph;
use ByDomain\ArchIM\Product\Infrastructure\Config\ProductConfig;
use ByDomain\ArchIM\Product\Infrastructure\Converter\ProductIdentifierConverter;
use ByDomain\ArchIM\Product\Infrastructure\Converter\ProductRelationshipIdConverter;
use ByDomain\ArchIM\Product\Infrastructure\PublicEvent\ProductPublicEventTranslator;
use ByDomain\ArchIM\Product\PublishedLanguage\ProductDefinitionGateway;
use ByDomain\ArchIM\Product\PublishedLanguage\ProductRelationshipGateway;
use ByDomain\ArchIM\Product\Relationship\Policy\ProductRelationshipDefiningPolicy;
use ByDomain\ArchIM\Product\Relationship\Policy\ProductRelationshipPolicies;
use ByDomain\ArchIM\Product\Relationship\ProductGraph;
use ByDomain\ArchIM\Product\Relationship\RelationshipsOfWithdrawnDefinitions;
use Ecotone\Lite\EcotoneLite;
use Ecotone\Lite\Test\FlowTestSupport;
use Ecotone\Messaging\Config\ModulePackageList;
use Ecotone\Messaging\Config\ServiceConfiguration;

/**
 * Product in memory: definitions and relationships in the in-memory event-sourced repository, the graph the policies
 * read in memory (`InMemoryProductGraph`), `product.housekeeping` an in-memory queue, public events recorded. Classes
 * are listed, not scanned, so the database read models stay out (they are tested on PostgreSQL).
 */
final class ProductTestSupport
{
    public static function bootstrap(?ProductRelationshipDefiningPolicy $policy = null): FlowTestSupport
    {
        $graph = new InMemoryProductGraph();
        $services = [new ProductPublicEventTranslator(), new ProductIdentifierConverter(), new ProductRelationshipIdConverter(), new RelationshipsOfWithdrawnDefinitions(), $graph];

        return EcotoneLite::bootstrapFlowTesting(
            classesToResolve: [ProductDefinition::class, ProductDefinitionGateway::class, ProductRelationship::class, ProductRelationshipGateway::class, ...array_map(get_class(...), $services)],
            containerOrAvailableServices: [
                ...$services,
                ProductGraph::class => $graph,
                ProductRelationshipDefiningPolicy::class => $policy ?? ProductRelationshipPolicies::defaults(),
            ],
            configuration: ServiceConfiguration::createWithDefaults()
                ->withEnvironment('test')
                ->withSkippedModulePackageNames(ModulePackageList::allPackagesExcept([ModulePackageList::ASYNCHRONOUS_PACKAGE]))
                ->withExtensionObjects(ProductConfig::inMemory()),
            addInMemoryEventSourcedRepository: true,
        );
    }

    public static function definitions(FlowTestSupport $ecotone): ProductDefinitionGateway
    {
        return $ecotone->getGateway(ProductDefinitionGateway::class);
    }

    public static function relationships(FlowTestSupport $ecotone): ProductRelationshipGateway
    {
        return $ecotone->getGateway(ProductRelationshipGateway::class);
    }
}
