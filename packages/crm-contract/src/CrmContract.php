<?php

declare(strict_types=1);

namespace ArchIM\Contract\Crm;

/**
 * Where the JSON Schemas of Crm's messages are (ADR 0013): one file per message, named after it, with its examples, and
 * the definitions they share. Only tests read them: the owner's, to check what it sends and accepts, and its consumers'.
 */
final class CrmContract
{
    /** Public events, `<public name>.json`. */
    public const string PUBLIC_EVENTS = __DIR__ . '/../schema/public-event/';

    /** The OpenAPI definition of CRM's HTTP API (`/crm/v1`). */
    public const string OPENAPI = __DIR__ . '/../api/openapi.yaml';
}
