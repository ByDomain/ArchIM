<?php

declare(strict_types=1);

namespace ArchIM\Contract\Party;

/**
 * Where the JSON Schemas of Party's messages are (ADR 0013): one file per message, named after it, with its examples, and
 * the definitions they share; and where the OpenAPI definition of its HTTP API is. Only tests read them: the owner's,
 * to check what it sends, accepts and answers, and its consumers'.
 */
final class PartyContract
{
    /** Public events, `<public name>.json`. */
    public const string PUBLIC_EVENTS = __DIR__ . '/../schema/public-event/';

    /** Commands and replies over the Distributed Bus, `<routing key>.json`. */
    public const string DISTRIBUTED = __DIR__ . '/../schema/distributed/';

    /** The OpenAPI definition of Party's HTTP API (`/party/v1`). */
    public const string OPENAPI = __DIR__ . '/../api/openapi.yaml';
}
