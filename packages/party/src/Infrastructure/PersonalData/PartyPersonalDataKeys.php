<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Infrastructure\PersonalData;

use ByDomain\ArchIM\PersonalData\DbalPersonalDataKeys;
use Interop\Queue\ConnectionFactory;

/**
 * Party's keys of personal data (ADR 0008), in its own database: the table of the shared mechanism
 * (`ByDomain\ArchIM\PersonalData`, ADR 0011). The runtime registers `in()` as the `PersonalDataKeys` service and its
 * migration runs `schemaSql()`.
 */
final class PartyPersonalDataKeys
{
    public const string TABLE = 'party_personal_data_keys';

    public static function in(ConnectionFactory $connectionFactory): DbalPersonalDataKeys
    {
        return new DbalPersonalDataKeys($connectionFactory, self::TABLE);
    }

    /** @return list<string> */
    public static function schemaSql(): array
    {
        return DbalPersonalDataKeys::schemaSql(self::TABLE);
    }
}
