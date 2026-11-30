<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Catalog;

use ByDomain\ArchIM\Catalog\Category\Categories;
use ByDomain\ArchIM\Catalog\Entry\OfferableProducts;
use ByDomain\ArchIM\Catalog\Fixtures\InMemoryCategories;
use ByDomain\ArchIM\Catalog\Fixtures\InMemoryOfferableProducts;
use ByDomain\ArchIM\Catalog\Infrastructure\Config\CatalogConfig;
use ByDomain\ArchIM\Catalog\Infrastructure\Converter\CatalogEntryIdConverter;
use ByDomain\ArchIM\Catalog\Infrastructure\PublicEvent\CatalogPublicEventTranslator;
use ByDomain\ArchIM\Catalog\PublishedLanguage\CatalogEntryGateway;
use ByDomain\ArchIM\Catalog\PublishedLanguage\CategoryTreeGateway;
use Ecotone\Lite\EcotoneLite;
use Ecotone\Lite\Test\FlowTestSupport;
use Ecotone\Messaging\Config\ModulePackageList;
use Ecotone\Messaging\Config\ServiceConfiguration;

/**
 * Catalog in memory: entries and category trees in the in-memory event-sourced repository, Product's definitions and
 * the categories as entries see them in memory (`InMemoryOfferableProducts`, `InMemoryCategories`), public events
 * recorded. Classes are listed, not scanned, so the database read
 * models and the receivers of Product's events stay out (they are tested on PostgreSQL).
 */
final class CatalogTestSupport
{
    public static function bootstrap(InMemoryOfferableProducts $products = new InMemoryOfferableProducts(), InMemoryCategories $categories = new InMemoryCategories()): FlowTestSupport
    {
        $services = [new CatalogPublicEventTranslator(), new CatalogEntryIdConverter()];

        return EcotoneLite::bootstrapFlowTesting(
            classesToResolve: [CatalogEntry::class, CatalogEntryGateway::class, CategoryTree::class, CategoryTreeGateway::class, ...array_map(get_class(...), $services)],
            containerOrAvailableServices: [...$services, OfferableProducts::class => $products, Categories::class => $categories],
            configuration: ServiceConfiguration::createWithDefaults()
                ->withEnvironment('test')
                ->withSkippedModulePackageNames(ModulePackageList::allPackagesExcept([ModulePackageList::ASYNCHRONOUS_PACKAGE]))
                ->withExtensionObjects(CatalogConfig::inMemory()),
            addInMemoryEventSourcedRepository: true,
        );
    }

    public static function categoryTrees(FlowTestSupport $ecotone): CategoryTreeGateway
    {
        return $ecotone->getGateway(CategoryTreeGateway::class);
    }

    public static function entries(FlowTestSupport $ecotone): CatalogEntryGateway
    {
        return $ecotone->getGateway(CatalogEntryGateway::class);
    }
}
