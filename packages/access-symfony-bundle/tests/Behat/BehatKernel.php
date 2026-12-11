<?php

declare(strict_types=1);

namespace ArchIM\AccessSymfonyBundle\Behat;

use ArchIM\AccessSymfonyBundle\App\AccessKernel;
use FriendsOfBehat\SymfonyExtension\Bundle\FriendsOfBehatSymfonyExtensionBundle;
use Psr\Clock\ClockInterface;

/**
 * The kernel of the Behat scenarios, made by the Symfony extension for Behat: Access's test kernel on a database of
 * its own (`archim_access_behat`, or `BEHAT_DATABASE_DSN`), emptied before every scenario, with a fixed clock.
 */
final class BehatKernel extends AccessKernel
{
    public const string DATABASE = 'archim_access_behat';

    public function __construct(string $environment = 'test', bool $debug = false)
    {
        parent::__construct(
            ['doctrine' => ['dbal' => ['url' => self::databaseOfScenarios()]]],
            [AccessApiContext::class => AccessApiContext::class, ClockInterface::class => FixedClock::class, 'clock' => FixedClock::class],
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
