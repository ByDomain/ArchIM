<?php

declare(strict_types=1);

namespace ArchIM\CatalogSymfonyBundle\Behat;

use ArchIM\CatalogSymfonyBundle\App\CatalogKernel;
use FriendsOfBehat\SymfonyExtension\Bundle\FriendsOfBehatSymfonyExtensionBundle;
use Psr\Clock\ClockInterface;

/**
 * The kernel of the Behat scenarios, made by the Symfony extension for Behat: Catalog's test kernel on a database of
 * its own (`BEHAT_DATABASE_DSN`, by default `DATABASE_DSN` naming the database `archim_catalog_behat`), emptied before
 * every scenario, with a fixed clock and the scenarios' context as a service.
 */
final class BehatKernel extends CatalogKernel
{
    public const string DATABASE = 'archim_catalog_behat';

    /** What the scenarios' deployment requires of an entry in the channel `web`, written in the bundle's configuration. */
    public const array COMPLETENESS = ['web' => ['locales' => ['pl-PL'], 'metadata_keys' => ['ean'], 'in_category' => true, 'party_roles' => ['manufacturer']]];

    public function __construct(string $environment = 'test', bool $debug = false)
    {
        parent::__construct(
            [
                'doctrine' => ['dbal' => ['url' => self::databaseOfScenarios()]],
                'archim_catalog' => ['completeness' => self::COMPLETENESS],
            ],
            [CatalogApiContext::class => CatalogApiContext::class, ClockInterface::class => FixedClock::class],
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
