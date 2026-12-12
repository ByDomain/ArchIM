<?php

declare(strict_types=1);

namespace ArchIM\ProductSymfonyBundle\Behat;

use ArchIM\ProductSymfonyBundle\App\ProductKernel;
use FriendsOfBehat\SymfonyExtension\Bundle\FriendsOfBehatSymfonyExtensionBundle;
use Psr\Clock\ClockInterface;

/**
 * The kernel of the Behat scenarios, made by the Symfony extension for Behat: Product's test kernel on a database of
 * its own (`BEHAT_DATABASE_DSN`, by default `DATABASE_DSN` naming the database `archim_product_behat`), emptied before every
 * scenario, with a fixed clock and the scenarios' context as a service.
 */
final class BehatKernel extends ProductKernel
{
    public const string DATABASE = 'archim_product_behat';

    public function __construct(string $environment = 'test', bool $debug = false)
    {
        parent::__construct(
            ['doctrine' => ['dbal' => ['url' => self::databaseOfScenarios()]]],
            [ProductApiContext::class => ProductApiContext::class, ClockInterface::class => FixedClock::class],
        );
    }

    public static function databaseOfScenarios(): string
    {
        $dsn = getenv('BEHAT_DATABASE_DSN');
        if (\is_string($dsn) && $dsn !== '') {
            return $dsn;
        }

        return preg_replace('~/[^/?]+(\?|$)~', '/' . self::DATABASE . '$1', self::databaseDsn(), 1) ?? self::databaseDsn();
    }

    public function registerBundles(): iterable
    {
        yield from parent::registerBundles();
        yield new FriendsOfBehatSymfonyExtensionBundle();
    }
}
