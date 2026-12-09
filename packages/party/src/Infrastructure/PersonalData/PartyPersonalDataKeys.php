<?php

declare(strict_types=1);

namespace ArchIM\Party\Infrastructure\PersonalData;

use ArchIM\PersonalData\DbalPersonalDataKeys;
use Interop\Queue\ConnectionFactory;

/**
 * Party's keys of personal data (ADR 0008), in its own database: the table of the shared mechanism
 * (`ArchIM\PersonalData`, ADR 0011). The runtime registers `in()` as the service `SERVICE`, Party's own id, so that
 * another module in the same kernel keeps its own keys (ADR 0024), and its migration runs `schemaSql()`.
 */
final class PartyPersonalDataKeys
{
    public const string SERVICE = 'party.personal_data_keys';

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
