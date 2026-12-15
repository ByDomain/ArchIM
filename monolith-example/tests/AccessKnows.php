<?php

declare(strict_types=1);

namespace ArchIM\MonolithExample;

use ArchIM\CrmSymfonyBundle\Security\CrmPermissions;
use ArchIM\Messaging\MessageHeaders;
use ArchIM\PartySymfonyBundle\Security\PartyPermissions;
use ArchIM\ProductAttributionSymfonyBundle\Security\ProductAttributionPermissions;
use ArchIM\ProductSymfonyBundle\Security\ProductPermissions;
use ArchIM\SecuritySymfonyBundle\Ecotone\AccessEvents;
use ArchIM\SecuritySymfonyBundle\Ecotone\SecurityContext;
use ArchIM\SecuritySymfonyBundle\User\AccountIdentity;
use ArchIM\Testing\Token\TestIssuer;
use Ecotone\Messaging\Config\ConfiguredMessagingSystem;
use Ecotone\Messaging\Conversion\MediaType;
use Ecotone\Messaging\Endpoint\ExecutionPollingMetadata;
use Ecotone\Modelling\EventBus;
use Ramsey\Uuid\Uuid;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * What Access tells the kernel of the one caller of the scenarios: an administrator holding every permission of Party,
 * Product, Product attribution and CRM everywhere. Access's public events are published in the kernel and projected by
 * the security bundle's consumer, once for the four modules.
 */
final class AccessKnows
{
    public const string ADMINISTRATOR = 'monolith-administrator';

    private static int $version = 0;

    public static function administrator(KernelInterface $kernel): void
    {
        self::publish($kernel, AccessEvents::ROLE_DEFINED, ['id' => 'monolith-administrator', 'permissions' => [
            PartyPermissions::VIEW, PartyPermissions::REGISTER, PartyPermissions::CHANGE, PartyPermissions::PERSONAL_DATA,
            ProductPermissions::VIEW, ProductPermissions::DEFINE, ProductPermissions::PUBLISH,
            ProductAttributionPermissions::VIEW, ProductAttributionPermissions::LINK,
            CrmPermissions::VIEW, CrmPermissions::EDIT, CrmPermissions::SELL, CrmPermissions::ERASE,
        ]]);
        self::publish($kernel, AccessEvents::ACCOUNT_REGISTERED, [
            'id' => self::accountId(),
            'kind' => 'person',
            'issuer' => TestIssuer::DEFAULT_ISSUER,
            'subject' => self::ADMINISTRATOR,
            'status' => 'active',
            'party' => null,
        ]);
        self::publish($kernel, AccessEvents::ROLE_GRANTED, ['id' => self::accountId(), 'role' => 'monolith-administrator', 'resource' => null]);
    }

    /** The `Authorization` header of the administrator's requests to the API of the given audience. */
    public static function bearer(string $audience): string
    {
        return 'Bearer ' . new TestIssuer(new NativeClock())->accessToken(self::ADMINISTRATOR, $audience);
    }

    private static function accountId(): string
    {
        return AccountIdentity::of(TestIssuer::DEFAULT_ISSUER, self::ADMINISTRATOR);
    }

    /** @param array<string, mixed> $payload */
    private static function publish(KernelInterface $kernel, string $name, array $payload): void
    {
        $container = $kernel->getContainer()->get('test.service_container');
        $eventBus = $container->get(EventBus::class);
        \assert($eventBus instanceof EventBus);
        $eventBus->publishWithRouting($name, ['version' => ++self::$version, ...$payload], MediaType::APPLICATION_X_PHP, [MessageHeaders::PUBLIC_EVENT_ID => Uuid::uuid4()->toString()]);
        $messaging = $container->get(ConfiguredMessagingSystem::class);
        \assert($messaging instanceof ConfiguredMessagingSystem);
        $messaging->run(SecurityContext::ACCESS_EVENTS, ExecutionPollingMetadata::createWithTestingSetup(amountOfMessagesToHandle: 1, maxExecutionTimeInMilliseconds: 10000, failAtError: true));
    }
}
