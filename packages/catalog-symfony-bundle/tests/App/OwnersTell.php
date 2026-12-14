<?php

declare(strict_types=1);

namespace ArchIM\CatalogSymfonyBundle\App;

use ArchIM\Catalog\Infrastructure\Config\CatalogConfig;
use ArchIM\Contract\Product\ProductContract;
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
 * What Product tells Catalog's kernel: its public events, built from the examples of its schemas and checked against
 * them, published in the kernel and received on Catalog's own channel, as they arrive over the Distributed Bus. Each
 * event gets a later version than the one before.
 */
final class OwnersTell
{
    private static int $version = 0;

    /** Product published the version `$versionNumber` of the product type `$id`, named `$name`, valid from `$validFrom`. */
    public static function productTypePublished(KernelInterface $kernel, string $id, int $versionNumber, string $name, string $validFrom): void
    {
        $event = 'public.product.product_type_version_published';
        $example = Schemas::examples(ProductContract::PUBLIC_EVENTS . $event . '.json')[0];
        \assert(\is_array($example['definition']));
        self::publish($kernel, $event, [
            'id' => $id,
            'versionNumber' => $versionNumber,
            'validFrom' => $validFrom,
            'definition' => ['id' => ['type' => 'TEXT', 'value' => $id], 'name' => $name] + $example['definition'],
        ]);
    }

    /**
     * Product withdrew the product type `$id` from `$withdrawnFrom`; Catalog withdraws its entries then, one message per
     * entry on its housekeeping channel, each handled here.
     */
    public static function productTypeWithdrawn(KernelInterface $kernel, string $id, string $withdrawnFrom): void
    {
        self::publish($kernel, 'public.product.product_type_withdrawn', ['id' => $id, 'withdrawnFrom' => $withdrawnFrom]);
        $connection = $kernel->getContainer()->get('test.service_container')->get('doctrine.dbal.default_connection');
        \assert($connection instanceof Connection);
        $waiting = (int) $connection->fetchOne('SELECT count(*) FROM enqueue WHERE queue = ?', [CatalogConfig::HOUSEKEEPING]);
        // a run of one message each: under the scenarios' fixed clock, a run would never reach its next poll
        for ($message = 0; $message < $waiting; ++$message) {
            self::run($kernel, CatalogConfig::HOUSEKEEPING);
        }
    }

    /** @param array<string, mixed> $fields over the first example of the event's schema, which the result must match */
    private static function publish(KernelInterface $kernel, string $name, array $fields): void
    {
        $schema = ProductContract::PUBLIC_EVENTS . $name . '.json';
        $payload = ['version' => ++self::$version, ...$fields] + Schemas::examples($schema)[0];
        Schemas::assertMatches($schema, $payload);
        $eventBus = $kernel->getContainer()->get('test.service_container')->get(EventBus::class);
        \assert($eventBus instanceof EventBus);
        $eventBus->publishWithRouting($name, $payload, MediaType::APPLICATION_X_PHP, [MessageHeaders::PUBLIC_EVENT_ID => Uuid::uuid4()->toString()]);
        self::run($kernel, CatalogConfig::PRODUCT_EVENTS);
    }

    private static function run(KernelInterface $kernel, string $channel): void
    {
        $messaging = $kernel->getContainer()->get('test.service_container')->get(ConfiguredMessagingSystem::class);
        \assert($messaging instanceof ConfiguredMessagingSystem);
        $messaging->run($channel, ExecutionPollingMetadata::createWithTestingSetup(amountOfMessagesToHandle: 1, maxExecutionTimeInMilliseconds: 10000, failAtError: true));
    }
}
