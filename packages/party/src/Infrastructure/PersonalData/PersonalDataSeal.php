<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Infrastructure\PersonalData;

use ByDomain\ArchIM\Party\PublishedLanguage\PartyId;

/**
 * Seals personal data inside stored events with the person's key (XSalsa20-Poly1305, libsodium secretbox) and opens
 * it again. A sealed value is stored as `{"sealed": "<base64 nonce + ciphertext>"}` in place of the plain one; a value
 * that cannot be opened any more (the key was forgotten, or replaced after an erasure) reads as erased (null).
 */
final readonly class PersonalDataSeal
{
    private const string SEALED = 'sealed';

    public function __construct(private PersonalDataKeys $keys) {}

    /**
     * Data that may be personal (a person's name, the registered identifiers and address details of any party), sealed
     * with the party's key. The key is created with the first sealed value, and again after an erasure, so data given
     * after an erasure is sealed with a new key and earlier data stays unreadable.
     *
     * @param array<string, mixed> $value
     *
     * @return array<string, mixed>
     */
    public function seal(PartyId $partyId, array $value): array
    {
        return self::sealWith($this->keys->keyFor($partyId), $value);
    }

    /**
     * @param array<string, mixed> $stored
     *
     * @return array<string, mixed>|null the plain value, or null when it was erased
     */
    public function open(PartyId $partyId, array $stored): ?array
    {
        if (!isset($stored[self::SEALED])) {
            return $stored;
        }
        $key = $this->keys->keyOf($partyId);
        $sealed = base64_decode((string) $stored[self::SEALED], true);
        if ($key === null || $sealed === false || \strlen($sealed) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
            return null;
        }
        $plain = sodium_crypto_secretbox_open(substr($sealed, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), substr($sealed, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), $key);

        return $plain === false ? null : json_decode($plain, true, flags: \JSON_THROW_ON_ERROR);
    }

    /**
     * @param array<string, mixed> $value
     *
     * @return array{sealed: string}
     */
    private static function sealWith(string $key, array $value): array
    {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);

        return [self::SEALED => base64_encode($nonce . sodium_crypto_secretbox(json_encode($value, \JSON_THROW_ON_ERROR), $nonce, $key))];
    }
}
