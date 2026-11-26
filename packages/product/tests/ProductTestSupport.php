<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product;

use ByDomain\ArchIM\Product\Infrastructure\Converter\ProductIdentifierConverter;
use ByDomain\ArchIM\Product\Infrastructure\PublicEvent\ProductPublicEventTranslator;
use ByDomain\ArchIM\Product\PublishedLanguage\ProductDefinitionGateway;
use Ecotone\Lite\EcotoneLite;
use Ecotone\Lite\Test\FlowTestSupport;
use Ecotone\Messaging\Config\ModulePackageList;
use Ecotone\Messaging\Config\ServiceConfiguration;

/**
 * Product in memory: definitions in the in-memory event-sourced repository, public events recorded. Classes are listed,
 * not scanned, so the database read model stays out (it is tested on PostgreSQL).
 */
final class ProductTestSupport
{
    public static function bootstrap(): FlowTestSupport
    {
        return EcotoneLite::bootstrapFlowTesting(
            classesToResolve: [ProductDefinition::class, ProductDefinitionGateway::class, ProductPublicEventTranslator::class, ProductIdentifierConverter::class],
            containerOrAvailableServices: [new ProductPublicEventTranslator(), new ProductIdentifierConverter()],
            configuration: ServiceConfiguration::createWithDefaults()
                ->withEnvironment('test')
                ->withSkippedModulePackageNames(ModulePackageList::allPackages()),
            addInMemoryEventSourcedRepository: true,
        );
    }

    public static function definitions(FlowTestSupport $ecotone): ProductDefinitionGateway
    {
        return $ecotone->getGateway(ProductDefinitionGateway::class);
    }
}
