<?php

declare(strict_types=1);

namespace ArchIM\Testing\Token;

use Jose\Component\Core\AlgorithmManager;
use Jose\Component\Core\JWK;
use Jose\Component\Core\JWKSet;
use Jose\Component\KeyManagement\JWKFactory;
use Jose\Component\Signature\Algorithm\RS256;
use Jose\Component\Signature\JWSBuilder;
use Jose\Component\Signature\Serializer\CompactSerializer;
use Psr\Clock\ClockInterface;

/**
 * An OpenID Connect issuer for the scenarios of the apps (ADR 0007): signed access tokens as a provider issues them,
 * and the key set a module validates them with, without a provider running. Signed with RS256, as Keycloak signs by
 * default, so no extension beyond OpenSSL is needed.
 *
 * The key is made once per process and kept for every issuer of the run; a forged token is signed with another key
 * under the same key id, as an attacker who knows the key id would sign it.
 */
final readonly class TestIssuer
{
    public const string DEFAULT_ISSUER = 'https://issuer.archim.test/realms/archim';

    public const string KEY_ID = 'archim-test-issuer';

    public function __construct(
        private ClockInterface $clock,
        public string $issuer = self::DEFAULT_ISSUER,
    ) {}

    /**
     * The JSON Web Key Set a module fetches from the issuer, as the array to encode.
     *
     * @return array{keys: list<array<string, mixed>>}
     */
    public function keySet(): array
    {
        /** @var array{keys: list<array<string, mixed>>} */
        return json_decode(json_encode(new JWKSet([self::key()->toPublic()]), \JSON_THROW_ON_ERROR), true, flags: \JSON_THROW_ON_ERROR);
    }

    /**
     * An access token of `subject` for `audience`, valid for `lifetime` seconds from the clock's now (a negative
     * lifetime gives an expired token). `claims` are added, or replace the standard ones.
     *
     * @param string|list<string>  $audience
     * @param array<string, mixed> $claims
     */
    public function accessToken(string $subject, string|array $audience, array $claims = [], int $lifetime = 300): string
    {
        return $this->signed(self::key(), $subject, $audience, $claims, $lifetime);
    }

    /**
     * A token like `accessToken`'s, signed with a key the issuer never published.
     *
     * @param string|list<string>  $audience
     * @param array<string, mixed> $claims
     */
    public function forgedAccessToken(string $subject, string|array $audience, array $claims = [], int $lifetime = 300): string
    {
        return $this->signed(self::newKey(), $subject, $audience, $claims, $lifetime);
    }

    /**
     * @param string|list<string>  $audience
     * @param array<string, mixed> $claims
     */
    private function signed(JWK $key, string $subject, string|array $audience, array $claims, int $lifetime): string
    {
        $now = $this->clock->now()->getTimestamp();
        $payload = [
            'iss' => $this->issuer,
            'sub' => $subject,
            'aud' => $audience,
            'iat' => $now,
            'nbf' => $now,
            'exp' => $now + $lifetime,
            'jti' => bin2hex(random_bytes(16)),
            'typ' => 'Bearer',
            ...$claims,
        ];
        $token = (new JWSBuilder(new AlgorithmManager([new RS256()])))
            ->create()
            ->withPayload(json_encode($payload, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES))
            ->addSignature($key, ['alg' => 'RS256', 'typ' => 'JWT', 'kid' => self::KEY_ID])
            ->build();

        return (new CompactSerializer())->serialize($token, 0);
    }

    private static function key(): JWK
    {
        static $key = null;

        return $key ??= self::newKey();
    }

    private static function newKey(): JWK
    {
        return JWKFactory::createRSAKey(2048, ['alg' => 'RS256', 'use' => 'sig', 'kid' => self::KEY_ID]);
    }
}
