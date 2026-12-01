<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\PersonalData;

/**
 * Seals personal data inside stored events with the party's key (XSalsa20-Poly1305, libsodium secretbox) and opens it
 * again. A sealed value is stored as `{"sealed": "<base64 nonce + ciphertext>"}` in place of the plain one; a value
 * that cannot be opened any more (the key was forgotten, or replaced after an erasure) reads as erased (null). A plain
 * value (stored before it was sealed) is read as it is.
 */
final readonly class PersonalDataSeal
{
    private const string SEALED = 'sealed';

    public function __construct(private PersonalDataKeys $keys) {}

    /**
     * Data that may be personal, sealed with the party's key. The key is created with the first sealed value, and again
     * after an erasure, so data given after an erasure is sealed with a new key and earlier data stays unreadable.
     *
     * @param array<string, mixed> $value
     *
     * @return array{sealed: string}
     */
    public function seal(string|\Stringable $partyId, array $value): array
    {
        $key = $this->keys->keyFor($partyId);
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);

        return [self::SEALED => base64_encode($nonce . sodium_crypto_secretbox(json_encode($value, \JSON_THROW_ON_ERROR), $nonce, $key))];
    }

    /**
     * @param array<string, mixed> $stored
     *
     * @return array<string, mixed>|null the plain value, or null when it was erased
     */
    public function open(string|\Stringable $partyId, array $stored): ?array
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
}
