<?php

declare(strict_types=1);

namespace ArchIM\CrmSymfonyBundle\App;

use ArchIM\Contract\Party\PartyContract;
use ArchIM\Crm\Infrastructure\Config\CrmConfig;
use ArchIM\Messaging\MessageHeaders;
use ArchIM\Testing\Behat\Schemas;
use Ecotone\Messaging\Config\ConfiguredMessagingSystem;
use Ecotone\Messaging\Conversion\MediaType;
use Ecotone\Messaging\Endpoint\ExecutionPollingMetadata;
use Ecotone\Modelling\EventBus;
use Ramsey\Uuid\Uuid;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * What Party tells CRM's kernel: its public events, built from the examples of their schemas and checked against them,
 * published in the kernel and received on CRM's channel of Party's events, as they arrive over the Distributed Bus.
 * Each event gets a later version than the one before.
 */
final class OwnersTell
{
    private static int $version = 0;

    /** Party registered the person `$party`. */
    public static function personRegistered(KernelInterface $kernel, string $party, string $firstName = 'Jan', string $lastName = 'Kowalski'): void
    {
        self::publish($kernel, 'public.party.person_registered', ['id' => $party, 'firstName' => $firstName, 'lastName' => $lastName]);
    }

    /** Party registered the organisation `$party` named `$name`. */
    public static function organizationRegistered(KernelInterface $kernel, string $party, string $name): void
    {
        self::publish($kernel, 'public.party.organization_registered', [
            'id' => $party,
            'names' => [['name' => $name, 'use' => 'general', 'validFrom' => null, 'validTo' => null]],
        ]);
    }

    /** Party erased the personal data of the person `$party` at `$erasedAt`. */
    public static function personalDataErased(KernelInterface $kernel, string $party, string $erasedAt): void
    {
        self::publish($kernel, 'public.party.personal_data_erased', ['id' => $party, 'erasedAt' => $erasedAt]);
    }

    /** @param array<string, mixed> $fields over the first example of the event's schema, which the result must match */
    private static function publish(KernelInterface $kernel, string $name, array $fields): void
    {
        $schema = PartyContract::PUBLIC_EVENTS . $name . '.json';
        $payload = ['version' => ++self::$version, ...$fields] + Schemas::examples($schema)[0];
        Schemas::assertMatches($schema, $payload);
        $container = $kernel->getContainer()->get('test.service_container');
        $eventBus = $container->get(EventBus::class);
        \assert($eventBus instanceof EventBus);
        $eventBus->publishWithRouting($name, $payload, MediaType::APPLICATION_X_PHP, [MessageHeaders::PUBLIC_EVENT_ID => Uuid::uuid4()->toString()]);
        $messaging = $container->get(ConfiguredMessagingSystem::class);
        \assert($messaging instanceof ConfiguredMessagingSystem);
        $messaging->run(CrmConfig::PARTY_EVENTS, ExecutionPollingMetadata::createWithTestingSetup(amountOfMessagesToHandle: 1, maxExecutionTimeInMilliseconds: 10000, failAtError: true));
    }
}
