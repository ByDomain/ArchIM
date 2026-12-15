<?php

declare(strict_types=1);

namespace ArchIM\Ordering\Infrastructure;

use ArchIM\Messaging\Assembly\ModuleAssembly;
use ArchIM\Messaging\Republication\RepublishableHistory;
use ArchIM\Ordering\Fulfillment\OrderServicesLocator;
use ArchIM\Ordering\Infrastructure\Config\OrderingConfig;
use ArchIM\Ordering\Infrastructure\ReadModel\OrdersProjection;
use ArchIM\Ordering\RoleValidation\RoleValidationPolicyLocator;
use Interop\Queue\ConnectionFactory;

/**
 * Ordering as a runtime assembles it (ADR 0024): its namespace, its ports with their defaults, its channel, the tables
 * its migration creates, and no history to re-publish.
 */
final class OrderingAssembly implements ModuleAssembly
{
    public const string NAME = OrderingConfig::SERVICE_NAME;

    public function name(): string
    {
        return self::NAME;
    }

    public function namespaces(): array
    {
        return ['ArchIM\Ordering'];
    }

    /**
     * The fulfillers running in the same deployment, by process (none by default: every process is fulfilled in
     * another deployment, from the public events), and the policies of the roles in the orders of a process (none by
     * default: every role is allowed).
     */
    public function ports(): array
    {
        return [
            OrderServicesLocator::class => OrderServicesLocator::class,
            RoleValidationPolicyLocator::class => RoleValidationPolicyLocator::class,
        ];
    }

    public function port(string $id, ConnectionFactory $connectionFactory): object
    {
        return match ($id) {
            OrderServicesLocator::class => new OrderServicesLocator(),
            RoleValidationPolicyLocator::class => new RoleValidationPolicyLocator(),
            default => throw new \InvalidArgumentException(\sprintf('Ordering has no port %s', $id)),
        };
    }

    /** `ordering.replies`, the replies to orderers behind its outbox. */
    public function extensionObjects(): array
    {
        return OrderingConfig::extensionObjects();
    }

    /** The orders the queries across orders and the HTTP API read, listed before there are any. */
    public function schemaSql(): array
    {
        return OrdersProjection::schemaSql();
    }

    /**
     * None: Ordering's public events start work in the processes that fulfil orders, and do not build state a later
     * consumer needs (ADR 0010).
     */
    public function republishableHistory(): ?RepublishableHistory
    {
        return null;
    }
}
