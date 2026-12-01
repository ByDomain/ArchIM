<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Crm;

use ByDomain\ArchIM\Crm\Fixtures\InMemoryKnownInteractions;
use ByDomain\ArchIM\Crm\Fixtures\InMemoryKnownParties;
use ByDomain\ArchIM\Crm\Fixtures\Opportunities;
use ByDomain\ArchIM\Crm\Infrastructure\Config\CrmConfig;
use ByDomain\ArchIM\Crm\Infrastructure\Converter\ConsentIdConverter;
use ByDomain\ArchIM\Crm\Infrastructure\Converter\InteractionIdConverter;
use ByDomain\ArchIM\Crm\Infrastructure\Converter\OpportunityIdConverter;
use ByDomain\ArchIM\Crm\Infrastructure\PublicEvent\CrmPublicEventTranslator;
use ByDomain\ArchIM\Crm\Interaction\KnownInteractions;
use ByDomain\ArchIM\Crm\Opportunity\Pipeline;
use ByDomain\ArchIM\Crm\Party\KnownParties;
use ByDomain\ArchIM\Crm\PublishedLanguage\ConsentGateway;
use ByDomain\ArchIM\Crm\PublishedLanguage\InteractionGateway;
use ByDomain\ArchIM\Crm\PublishedLanguage\OpportunityGateway;
use Ecotone\Lite\EcotoneLite;
use Ecotone\Lite\Test\FlowTestSupport;
use Ecotone\Messaging\Config\ModulePackageList;
use Ecotone\Messaging\Config\ServiceConfiguration;

/**
 * CRM in memory: interactions in the in-memory event-sourced repository, the parties CRM knows in memory
 * (`InMemoryKnownParties`), public events recorded. Classes are listed, not scanned, so the database read models and
 * the receivers of Party's events stay out (they are tested on PostgreSQL).
 */
final class CrmTestSupport
{
    public static function bootstrap(InMemoryKnownParties $parties = new InMemoryKnownParties(), InMemoryKnownInteractions $interactions = new InMemoryKnownInteractions()): FlowTestSupport
    {
        $services = [new CrmPublicEventTranslator(), new InteractionIdConverter(), new ConsentIdConverter(), new OpportunityIdConverter()];

        return EcotoneLite::bootstrapFlowTesting(
            classesToResolve: [Interaction::class, InteractionGateway::class, Consent::class, ConsentGateway::class, Opportunity::class, OpportunityGateway::class, ...array_map(get_class(...), $services)],
            containerOrAvailableServices: [...$services, KnownParties::class => $parties, KnownInteractions::class => $interactions, Pipeline::class => Opportunities::pipeline()],
            configuration: ServiceConfiguration::createWithDefaults()
                ->withEnvironment('test')
                ->withSkippedModulePackageNames(ModulePackageList::allPackagesExcept([ModulePackageList::ASYNCHRONOUS_PACKAGE]))
                ->withExtensionObjects(CrmConfig::inMemory()),
            addInMemoryEventSourcedRepository: true,
        );
    }

    public static function consents(FlowTestSupport $ecotone): ConsentGateway
    {
        return $ecotone->getGateway(ConsentGateway::class);
    }

    public static function opportunities(FlowTestSupport $ecotone): OpportunityGateway
    {
        return $ecotone->getGateway(OpportunityGateway::class);
    }

    public static function interactions(FlowTestSupport $ecotone): InteractionGateway
    {
        return $ecotone->getGateway(InteractionGateway::class);
    }
}
