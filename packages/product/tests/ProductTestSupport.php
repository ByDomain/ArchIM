<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product;

use ByDomain\ArchIM\Product\Fixtures\InMemoryProductGraph;
use ByDomain\ArchIM\Product\Fixtures\InMemoryProductPartyLinkGraph;
use ByDomain\ArchIM\Product\Infrastructure\Config\ProductConfig;
use ByDomain\ArchIM\Product\Infrastructure\Converter\ProductIdentifierConverter;
use ByDomain\ArchIM\Product\Infrastructure\Converter\ProductPartyLinkIdConverter;
use ByDomain\ArchIM\Product\Infrastructure\Converter\ProductRelationshipIdConverter;
use ByDomain\ArchIM\Product\Infrastructure\PublicEvent\ProductPublicEventTranslator;
use ByDomain\ArchIM\Product\PartyLink\Policy\ProductPartyLinkDefiningPolicy;
use ByDomain\ArchIM\Product\PartyLink\Policy\ProductPartyLinkPolicies;
use ByDomain\ArchIM\Product\PartyLink\ProductPartyLinkGraph;
use ByDomain\ArchIM\Product\PublishedLanguage\ProductDefinitionGateway;
use ByDomain\ArchIM\Product\PublishedLanguage\ProductPartyLinkGateway;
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
 * Product in memory: definitions, relationships and party links in the in-memory event-sourced repository, the graphs
 * the policies read in memory (`InMemoryProductGraph`, `InMemoryProductPartyLinkGraph`), `product.housekeeping` an
 * in-memory queue, public events recorded. Classes are listed, not scanned, so the database read models and the
 * receiver of Party's events stay out (they are tested on PostgreSQL).
 */
final class ProductTestSupport
{
    public static function bootstrap(
        ?ProductRelationshipDefiningPolicy $policy = null,
        ?ProductPartyLinkDefiningPolicy $linkPolicy = null,
        InMemoryProductPartyLinkGraph $linkGraph = new InMemoryProductPartyLinkGraph(),
    ): FlowTestSupport {
        $graph = new InMemoryProductGraph();
        $services = [new ProductPublicEventTranslator(), new ProductIdentifierConverter(), new ProductRelationshipIdConverter(), new ProductPartyLinkIdConverter(), new RelationshipsOfWithdrawnDefinitions(), $graph, $linkGraph];

        return EcotoneLite::bootstrapFlowTesting(
            classesToResolve: [
                ProductDefinition::class, ProductDefinitionGateway::class,
                ProductRelationship::class, ProductRelationshipGateway::class,
                ProductPartyLink::class, ProductPartyLinkGateway::class,
                ...array_map(get_class(...), $services),
            ],
            containerOrAvailableServices: [
                ...$services,
                ProductGraph::class => $graph,
                ProductRelationshipDefiningPolicy::class => $policy ?? ProductRelationshipPolicies::defaults(),
                ProductPartyLinkGraph::class => $linkGraph,
                ProductPartyLinkDefiningPolicy::class => $linkPolicy ?? ProductPartyLinkPolicies::defaults(),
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

    public static function partyLinks(FlowTestSupport $ecotone): ProductPartyLinkGateway
    {
        return $ecotone->getGateway(ProductPartyLinkGateway::class);
    }
}
