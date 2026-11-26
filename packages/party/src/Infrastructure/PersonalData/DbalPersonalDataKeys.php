<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Infrastructure\PersonalData;

use ByDomain\ArchIM\Party\Infrastructure\ReadModel\ReadModelConnection;
use ByDomain\ArchIM\Party\PublishedLanguage\PartyId;
use Doctrine\DBAL\Connection;
use Interop\Queue\ConnectionFactory;

/**
 * Keys in Party's own database, written in the command's transaction (the very `DbalConnectionFactory` Ecotone uses):
 * a key exists exactly when the events sealed with it were committed. Never cached between calls, so a key whose
 * transaction rolled back is never used again.
 *
 * The table is not created here: `schemaSql()` runs in the module's migration, outside any command's transaction (a
 * `CREATE TABLE` in a transaction that rolls back is rolled back with it).
 */
final readonly class DbalPersonalDataKeys implements PersonalDataKeys
{
    public const string TABLE = 'party_personal_data_keys';

    public function __construct(private ConnectionFactory $connectionFactory) {}

    public function keyOf(PartyId $partyId): ?string
    {
        $key = $this->connection()->fetchOne('SELECT key FROM ' . self::TABLE . ' WHERE party_id = ?', [(string) $partyId]);

        return $key === false ? null : (base64_decode((string) $key, true) ?: null);
    }

    /** One query when the key exists; when it does not, an insert (a concurrent one wins) and a second read. */
    public function keyFor(PartyId $partyId): string
    {
        $key = $this->keyOf($partyId);
        if ($key !== null) {
            return $key;
        }
        $this->connection()->executeStatement(
            'INSERT INTO ' . self::TABLE . ' (party_id, key) VALUES (?, ?) ON CONFLICT (party_id) DO NOTHING',
            [(string) $partyId, base64_encode(sodium_crypto_secretbox_keygen())],
        );

        return $this->keyOf($partyId) ?? throw new \LogicException('The personal data key of ' . $partyId . ' was not stored');
    }

    public function forget(PartyId $partyId): void
    {
        $this->connection()->delete(self::TABLE, ['party_id' => (string) $partyId]);
    }

    /** @return list<string> */
    public static function schemaSql(): array
    {
        return [
            'CREATE TABLE IF NOT EXISTS ' . self::TABLE . ' (
                party_id UUID PRIMARY KEY,
                key TEXT NOT NULL
            )',
        ];
    }

    private function connection(): Connection
    {
        return ReadModelConnection::of($this->connectionFactory);
    }
}
