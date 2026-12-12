<?php

declare(strict_types=1);

namespace ArchIM\ProductAttributionSymfonyBundle\App;

use ArchIM\Contract\Party\PartyContract;
use ArchIM\Contract\Product\ProductContract;
use ArchIM\Messaging\MessageHeaders;
use ArchIM\ProductAttribution\Infrastructure\Config\ProductAttributionConfig;
use ArchIM\Testing\JsonSchemaContract;
use Ecotone\Messaging\Config\ConfiguredMessagingSystem;
use Ecotone\Messaging\Conversion\MediaType;
use Ecotone\Messaging\Endpoint\ExecutionPollingMetadata;
use Ecotone\Modelling\EventBus;
use Ramsey\Uuid\Uuid;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * What Party and Product tell Product attribution's kernel: their public events, built from the examples of their
 * owners' schemas and checked against them, published in the kernel and received on Product attribution's own
 * channels, as they arrive over the Distributed Bus. Each event gets a later version than the one before.
 */
final class OwnersTell
{
    private static int $version = 0;

    /** Party registered the organization `$partyId`. */
    public static function organizationRegistered(KernelInterface $kernel, string $partyId): void
    {
        self::publish($kernel, PartyContract::PUBLIC_EVENTS, 'public.party.organization_registered', ['id' => $partyId], ProductAttributionConfig::PARTY_EVENTS);
    }

    /** Product published the first version of the product type `$value` (of the identifier's `$type`), valid from `$validFrom`. */
    public static function productTypePublished(KernelInterface $kernel, string $type, string $value, string $validFrom): void
    {
        $name = 'public.product.product_type_version_published';
        $example = JsonSchemaContract::examples(ProductContract::PUBLIC_EVENTS . $name . '.json')[0];
        \assert(\is_array($example['definition']));
        self::publish($kernel, ProductContract::PUBLIC_EVENTS, $name, [
            'id' => $value,
            'versionNumber' => 1,
            'validFrom' => $validFrom,
            'definition' => ['id' => ['type' => $type, 'value' => $value]] + $example['definition'],
        ], ProductAttributionConfig::PRODUCT_EVENTS);
    }

    public static function productTypeWithdrawn(KernelInterface $kernel, string $value, string $withdrawnFrom): void
    {
        self::publish($kernel, ProductContract::PUBLIC_EVENTS, 'public.product.product_type_withdrawn', ['id' => $value, 'withdrawnFrom' => $withdrawnFrom], ProductAttributionConfig::PRODUCT_EVENTS);
    }

    /**
     * Product related the assembly to its component, `CONSISTS_OF`, from `$validFrom`.
     *
     * @param array{type: string, value: string} $assembly
     * @param array{type: string, value: string} $component
     */
    public static function composed(KernelInterface $kernel, array $assembly, array $component, string $validFrom): void
    {
        self::publish($kernel, ProductContract::PUBLIC_EVENTS, 'public.product.product_relationship_added', [
            'id' => Uuid::uuid4()->toString(),
            'from' => $assembly,
            'type' => 'CONSISTS_OF',
            'to' => $component,
            'validFrom' => $validFrom,
            'validTo' => null,
        ], ProductAttributionConfig::PRODUCT_EVENTS);
    }

    /** @param array<string, mixed> $fields over the first example of the event's schema, which the result must match */
    private static function publish(KernelInterface $kernel, string $schemas, string $name, array $fields, string $channel): void
    {
        $schema = $schemas . $name . '.json';
        $payload = ['version' => ++self::$version, ...$fields] + JsonSchemaContract::examples($schema)[0];
        JsonSchemaContract::assertMatches($schema, $payload);
        $container = $kernel->getContainer()->get('test.service_container');
        $eventBus = $container->get(EventBus::class);
        \assert($eventBus instanceof EventBus);
        $eventBus->publishWithRouting($name, $payload, MediaType::APPLICATION_X_PHP, [MessageHeaders::PUBLIC_EVENT_ID => Uuid::uuid4()->toString()]);
        $messaging = $container->get(ConfiguredMessagingSystem::class);
        \assert($messaging instanceof ConfiguredMessagingSystem);
        $messaging->run($channel, ExecutionPollingMetadata::createWithTestingSetup(amountOfMessagesToHandle: 1, maxExecutionTimeInMilliseconds: 10000, failAtError: true));
    }
}
