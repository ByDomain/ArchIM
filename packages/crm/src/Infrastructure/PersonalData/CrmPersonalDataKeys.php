<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Crm\Infrastructure\PersonalData;

use ByDomain\ArchIM\PersonalData\DbalPersonalDataKeys;
use Interop\Queue\ConnectionFactory;

/**
 * CRM's keys of personal data (ADR 0011), in its own database: the table of the shared mechanism. The runtime registers
 * `in()` as the `PersonalDataKeys` service and its migration runs `schemaSql()`.
 */
final class CrmPersonalDataKeys
{
    public const string TABLE = 'crm_personal_data_keys';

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
