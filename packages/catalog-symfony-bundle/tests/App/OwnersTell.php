<?php

declare(strict_types=1);

namespace ArchIM\CatalogSymfonyBundle\App;

use ArchIM\Catalog\Infrastructure\Config\CatalogConfig;
use ArchIM\Contract\Party\PartyContract;
use ArchIM\Contract\Product\ProductContract;
use ArchIM\Contract\ProductAttribution\ProductAttributionContract;
use ArchIM\Messaging\MessageHeaders;
use ArchIM\Testing\Behat\Schemas;
use Doctrine\DBAL\Connection;
use Ecotone\Messaging\Config\ConfiguredMessagingSystem;
use Ecotone\Messaging\Conversion\MediaType;
use Ecotone\Messaging\Endpoint\ExecutionPollingMetadata;
use Ecotone\Modelling\EventBus;
use Ramsey\Uuid\Uuid;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * What Product, Product attribution and Party tell Catalog's kernel: their public events, built from the examples of
 * their schemas and checked against them, published in the kernel and received on Catalog's channel of their owner, as
 * they arrive over the Distributed Bus. Each event gets a later version than the one before.
 */
final class OwnersTell
{
    private static int $version = 0;

    /**
     * Product published the version `$versionNumber` of the product type `$id`, named `$name`, valid from `$validFrom`.
     *
     * @param array<string, mixed> $definition over the definition of the schema's example
     */
    public static function productTypePublished(KernelInterface $kernel, string $id, int $versionNumber, string $name, string $validFrom, array $definition = []): void
    {
        $event = 'public.product.product_type_version_published';
        $example = Schemas::examples(ProductContract::PUBLIC_EVENTS . $event . '.json')[0];
        \assert(\is_array($example['definition']));
        self::publish($kernel, ProductContract::PUBLIC_EVENTS, $event, CatalogConfig::PRODUCT_EVENTS, [
            'id' => $id,
            'versionNumber' => $versionNumber,
            'validFrom' => $validFrom,
            'definition' => ['id' => ['type' => 'TEXT', 'value' => $id], 'name' => $name, ...$definition] + $example['definition'],
        ]);
    }

    /**
     * Product withdrew the product type `$id` from `$withdrawnFrom`; Catalog withdraws its entries then, one message per
     * entry on its housekeeping channel, each handled here.
     */
    public static function productTypeWithdrawn(KernelInterface $kernel, string $id, string $withdrawnFrom): void
    {
        self::publish($kernel, ProductContract::PUBLIC_EVENTS, 'public.product.product_type_withdrawn', CatalogConfig::PRODUCT_EVENTS, ['id' => $id, 'withdrawnFrom' => $withdrawnFrom]);
        $connection = $kernel->getContainer()->get('test.service_container')->get('doctrine.dbal.default_connection');
        \assert($connection instanceof Connection);
        $waiting = (int) $connection->fetchOne('SELECT count(*) FROM enqueue WHERE queue = ?', [CatalogConfig::HOUSEKEEPING]);
        // a run of one message each: under the scenarios' fixed clock, a run would never reach its next poll
        for ($message = 0; $message < $waiting; ++$message) {
            self::run($kernel, CatalogConfig::HOUSEKEEPING);
        }
    }

    /** Product related the product type `$from` to `$to` by `$type` from `$validFrom`, one way or both; a quantity only of a composition. */
    public static function productsRelated(KernelInterface $kernel, string $from, string $type, string $to, bool $symmetric, string $validFrom): void
    {
        self::publish($kernel, ProductContract::PUBLIC_EVENTS, 'public.product.product_relationship_added', CatalogConfig::PRODUCT_EVENTS, [
            'id' => Uuid::uuid4()->toString(),
            'from' => ['type' => 'TEXT', 'value' => $from],
            'type' => $type,
            'to' => ['type' => 'TEXT', 'value' => $to],
            'symmetric' => $symmetric,
            'validFrom' => $validFrom,
        ] + ($type === 'CONSISTS_OF' ? [] : ['quantity' => null]));
    }

    /** Product attribution linked the party `$party` to the product type `$product` in `$role` from `$validFrom`. */
    public static function partyLinked(KernelInterface $kernel, string $product, string $role, string $party, string $validFrom): void
    {
        self::publish($kernel, ProductAttributionContract::PUBLIC_EVENTS, 'public.product_attribution.product_party_link_added', CatalogConfig::PRODUCT_ATTRIBUTION_EVENTS, [
            'id' => Uuid::uuid4()->toString(),
            'product' => ['type' => 'TEXT', 'value' => $product],
            'role' => $role,
            'party' => $party,
            'validFrom' => $validFrom,
        ]);
    }

    /** Party registered the organisation `$party` named `$name`. */
    public static function organizationRegistered(KernelInterface $kernel, string $party, string $name): void
    {
        self::publish($kernel, PartyContract::PUBLIC_EVENTS, 'public.party.organization_registered', CatalogConfig::PARTY_EVENTS, [
            'id' => $party,
            'names' => [['name' => $name, 'use' => 'general', 'validFrom' => null, 'validTo' => null]],
        ]);
    }

    /** @param array<string, mixed> $fields over the first example of the event's schema, which the result must match */
    private static function publish(KernelInterface $kernel, string $schemas, string $name, string $channel, array $fields): void
    {
        $schema = $schemas . $name . '.json';
        $payload = ['version' => ++self::$version, ...$fields] + Schemas::examples($schema)[0];
        Schemas::assertMatches($schema, $payload);
        $eventBus = $kernel->getContainer()->get('test.service_container')->get(EventBus::class);
        \assert($eventBus instanceof EventBus);
        $eventBus->publishWithRouting($name, $payload, MediaType::APPLICATION_X_PHP, [MessageHeaders::PUBLIC_EVENT_ID => Uuid::uuid4()->toString()]);
        self::run($kernel, $channel);
    }

    private static function run(KernelInterface $kernel, string $channel): void
    {
        $messaging = $kernel->getContainer()->get('test.service_container')->get(ConfiguredMessagingSystem::class);
        \assert($messaging instanceof ConfiguredMessagingSystem);
        $messaging->run($channel, ExecutionPollingMetadata::createWithTestingSetup(amountOfMessagesToHandle: 1, maxExecutionTimeInMilliseconds: 10000, failAtError: true));
    }
}
