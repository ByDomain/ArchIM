<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Crm;

use ByDomain\ArchIM\Crm\Fixtures\InMemoryKnownParties;
use ByDomain\ArchIM\Crm\Infrastructure\Config\CrmConfig;
use ByDomain\ArchIM\Crm\Infrastructure\Converter\ConsentIdConverter;
use ByDomain\ArchIM\Crm\Infrastructure\Converter\InteractionIdConverter;
use ByDomain\ArchIM\Crm\Infrastructure\PublicEvent\CrmPublicEventTranslator;
use ByDomain\ArchIM\Crm\Party\KnownParties;
use ByDomain\ArchIM\Crm\PublishedLanguage\ConsentGateway;
use ByDomain\ArchIM\Crm\PublishedLanguage\InteractionGateway;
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
    public static function bootstrap(InMemoryKnownParties $parties = new InMemoryKnownParties()): FlowTestSupport
    {
        $services = [new CrmPublicEventTranslator(), new InteractionIdConverter(), new ConsentIdConverter()];

        return EcotoneLite::bootstrapFlowTesting(
            classesToResolve: [Interaction::class, InteractionGateway::class, Consent::class, ConsentGateway::class, ...array_map(get_class(...), $services)],
            containerOrAvailableServices: [...$services, KnownParties::class => $parties],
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

    public static function interactions(FlowTestSupport $ecotone): InteractionGateway
    {
        return $ecotone->getGateway(InteractionGateway::class);
    }
}
