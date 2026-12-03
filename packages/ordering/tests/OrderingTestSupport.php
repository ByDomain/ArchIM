<?php

declare(strict_types=1);

namespace ArchIM\Ordering;

use ArchIM\Ordering\Fixture\Orderer;
use ArchIM\Ordering\Fixture\RecordingDistributedBus;
use ArchIM\Ordering\Fulfillment\OrderServicesLocator;
use ArchIM\Ordering\Infrastructure\Config\OrderingConfig;
use ArchIM\Ordering\Infrastructure\Converter\OrderReachedFinalStateConverter;
use ArchIM\Ordering\Infrastructure\Distributed\FulfillmentStateReceiver;
use ArchIM\Ordering\Infrastructure\PublicEvent\OrderingPublicEventTranslator;
use ArchIM\Ordering\PublishedLanguage\OrderGateway;
use ArchIM\Ordering\RoleValidation\RoleValidationPolicyLocator;
use Ecotone\Lite\EcotoneLite;
use Ecotone\Lite\Test\FlowTestSupport;
use Ecotone\Messaging\Config\ModulePackageList;
use Ecotone\Messaging\Config\ServiceConfiguration;
use Ecotone\Modelling\DistributedBus;

/**
 * Ordering in memory: the order in the in-memory event-sourced repository, the `ordering.replies` channel as an in-memory
 * queue, the Distributed Bus recorded. Classes are listed, not scanned, so the database read model stays out.
 */
final class OrderingTestSupport
{
    public static function bootstrap(
        OrderServicesLocator $fulfillers = new OrderServicesLocator(),
        RoleValidationPolicyLocator $roles = new RoleValidationPolicyLocator(),
        RecordingDistributedBus $distributedBus = new RecordingDistributedBus(),
    ): FlowTestSupport {
        return EcotoneLite::bootstrapFlowTesting(
            classesToResolve: [
                Order::class,
                OrderGateway::class,
                OrderFinishedReplier::class,
                OrderingPublicEventTranslator::class,
                FulfillmentStateReceiver::class,
                OrderReachedFinalStateConverter::class,
                OrderingConfig::class,
                Orderer::class,
            ],
            containerOrAvailableServices: [
                new OrderFinishedReplier(),
                new OrderingPublicEventTranslator(),
                new FulfillmentStateReceiver(),
                new OrderReachedFinalStateConverter(),
                new OrderingConfig(),
                OrderServicesLocator::class => $fulfillers,
                RoleValidationPolicyLocator::class => $roles,
                DistributedBus::class => $distributedBus,
            ],
            configuration: ServiceConfiguration::createWithDefaults()
                ->withEnvironment('test')
                ->withSkippedModulePackageNames(ModulePackageList::allPackagesExcept([ModulePackageList::ASYNCHRONOUS_PACKAGE])),
            addInMemoryStateStoredRepository: true,
            addInMemoryEventSourcedRepository: true,
        );
    }
}
