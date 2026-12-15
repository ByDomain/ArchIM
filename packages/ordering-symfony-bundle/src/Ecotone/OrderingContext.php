<?php

declare(strict_types=1);

namespace ArchIM\OrderingSymfonyBundle\Ecotone;

use ArchIM\Ordering\Infrastructure\OrderingAssembly;
use Ecotone\Messaging\Attribute\ServiceContext;

/**
 * Ordering's own channel in the kernel (`OrderingAssembly::extensionObjects()`): `ordering.replies`, the replies to
 * orderers, an AMQP channel behind the outbox `ordering.replies_dbal`.
 */
final class OrderingContext
{
    /** @return list<object> */
    #[ServiceContext]
    public function channels(): array
    {
        return new OrderingAssembly()->extensionObjects();
    }
}
