<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\PersonalData;

use Doctrine\DBAL\Connection;
use Ecotone\Dbal\DbalReconnectableConnectionFactory;
use Ecotone\Enqueue\CachedConnectionFactory;
use Enqueue\Dbal\DbalContext;
use Interop\Queue\ConnectionFactory;

/**
 * Keys in the module's own database, in a table the module names, written in the command's transaction (the very
 * `DbalConnectionFactory` Ecotone uses): a key exists exactly when the events sealed with it were committed. Never
 * cached between calls, so a key whose transaction rolled back is never used again.
 *
 * The table is not created here: `schemaSql()` runs in the module's migration, outside any command's transaction (a
 * `CREATE TABLE` in a transaction that rolls back is rolled back with it).
 */
final readonly class DbalPersonalDataKeys implements PersonalDataKeys
{
    public function __construct(
        private ConnectionFactory $connectionFactory,
        private string $table,
    ) {}

    public function keyOf(string|\Stringable $partyId): ?string
    {
        $key = $this->connection()->fetchOne('SELECT key FROM ' . $this->table . ' WHERE party_id = ?', [(string) $partyId]);

        return $key === false ? null : (base64_decode((string) $key, true) ?: null);
    }

    /** One query when the key exists; when it does not, an insert (a concurrent one wins) and a second read. */
    public function keyFor(string|\Stringable $partyId): string
    {
        $key = $this->keyOf($partyId);
        if ($key !== null) {
            return $key;
        }
        $this->connection()->executeStatement(
            'INSERT INTO ' . $this->table . ' (party_id, key) VALUES (?, ?) ON CONFLICT (party_id) DO NOTHING',
            [(string) $partyId, base64_encode(sodium_crypto_secretbox_keygen())],
        );

        return $this->keyOf($partyId) ?? throw new \LogicException('The personal data key of ' . $partyId . ' was not stored');
    }

    public function forget(string|\Stringable $partyId): void
    {
        $this->connection()->delete($this->table, ['party_id' => (string) $partyId]);
    }

    /** @return list<string> */
    public static function schemaSql(string $table): array
    {
        return [
            'CREATE TABLE IF NOT EXISTS ' . $table . ' (
                party_id UUID PRIMARY KEY,
                key TEXT NOT NULL
            )',
        ];
    }

    private function connection(): Connection
    {
        $context = CachedConnectionFactory::createFor(new DbalReconnectableConnectionFactory($this->connectionFactory))->createContext();
        \assert($context instanceof DbalContext);

        return $context->getDbalConnection();
    }
}
