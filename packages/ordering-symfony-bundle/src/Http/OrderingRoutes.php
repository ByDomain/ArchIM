<?php

declare(strict_types=1);

namespace ArchIM\OrderingSymfonyBundle\Http;

/** Names of the routes of Ordering's HTTP API, defined in `config/routes.php`. */
final class OrderingRoutes
{
    public const string PREFIX = '/ordering/v1';
    public const string ORDER = 'archim_ordering_order';
    public const string LINE = 'archim_ordering_line';
}
