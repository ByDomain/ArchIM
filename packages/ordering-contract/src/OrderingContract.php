<?php

declare(strict_types=1);

namespace ArchIM\Contract\Ordering;

/**
 * Where the JSON Schemas of Ordering's messages are (ADR 0013): one file per message, named after it, with its examples, and
 * the definitions they share, and the OpenAPI definition of its HTTP API. Only tests read them: the owner's, to check what it
 * sends and accepts, and its consumers'.
 */
final class OrderingContract
{
    /** Public events, `<public name>.json`. */
    public const string PUBLIC_EVENTS = __DIR__ . '/../schema/public-event/';

    /** Commands and replies over the Distributed Bus, `<routing key>.json`. */
    public const string DISTRIBUTED = __DIR__ . '/../schema/distributed/';

    /** The OpenAPI definition of Ordering's HTTP API (`/ordering/v1`). */
    public const string OPENAPI = __DIR__ . '/../api/openapi.yaml';
}
