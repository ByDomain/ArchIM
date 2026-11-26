<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Infrastructure\ReadModel;

use ByDomain\ArchIM\Party\Infrastructure\Converter\StoredValues;
use Doctrine\DBAL\Connection;
use Ecotone\Dbal\DbalReconnectableConnectionFactory;
use Ecotone\Enqueue\CachedConnectionFactory;
use Enqueue\Dbal\DbalContext;
use Interop\Queue\ConnectionFactory;

/**
 * The connection of the read models. Built from the very `DbalConnectionFactory` service Ecotone uses, so projections
 * write in the command's transaction and queries see what the command wrote.
 *
 * @internal
 */
final class ReadModelConnection
{
    public static function of(ConnectionFactory $connectionFactory): Connection
    {
        $context = CachedConnectionFactory::createFor(new DbalReconnectableConnectionFactory($connectionFactory))->createContext();
        \assert($context instanceof DbalContext);

        return $context->getDbalConnection();
    }

    /** The condition that a row with `valid_from` / `valid_to` (null for an open end) is valid at `:validAt`. */
    public static function validAt(string $alias = ''): string
    {
        $prefix = $alias === '' ? '' : $alias . '.';

        return \sprintf('(%1$svalid_from IS NULL OR %1$svalid_from <= :validAt) AND (%1$svalid_to IS NULL OR %1$svalid_to >= :validAt)', $prefix);
    }

    public static function at(\DateTimeImmutable $validAt): string
    {
        return StoredValues::date($validAt);
    }

    public static function toDate(?string $value): ?\DateTimeImmutable
    {
        return $value === null ? null : new \DateTimeImmutable($value);
    }
}
