<?php

declare(strict_types=1);

namespace ArchIM\Contract\Access;

/**
 * Where the JSON Schemas of Access's messages are (ADR 0013): one file per message, named after it, with its examples,
 * and the definitions they share. Only tests read them: the owner's, to check what it sends and accepts, and its
 * consumers'.
 */
final class AccessContract
{
    /** Public events, `<public name>.json`. */
    public const string PUBLIC_EVENTS = __DIR__ . '/../schema/public-event/';

    /** Commands Access accepts over the Distributed Bus, `<routing key>.json`. */
    public const string DISTRIBUTED = __DIR__ . '/../schema/distributed/';

    /** The OpenAPI definition of Access's HTTP API (`/access/v1`). */
    public const string OPENAPI = __DIR__ . '/../api/openapi.yaml';
}
