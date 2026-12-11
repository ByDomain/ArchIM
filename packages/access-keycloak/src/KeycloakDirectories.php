<?php

declare(strict_types=1);

namespace ArchIM\AccessKeycloak;

use ArchIM\Access\ProviderDirectory\ProviderDirectories;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/** Access's `ProviderDirectories` made of Keycloak realms, each the directory of the issuer of its tokens. */
final class KeycloakDirectories
{
    public static function of(HttpClientInterface $http, KeycloakRealm ...$realms): ProviderDirectories
    {
        $directories = [];
        foreach ($realms as $realm) {
            $directories[$realm->issuer()->value] = new KeycloakDirectory($http, $realm);
        }

        return ProviderDirectories::configured($directories);
    }

    /**
     * The directory of one issuer, as an application configures it from its environment: none when no server URL is
     * given, for a provider whose people its operator manages there.
     */
    public static function configured(
        HttpClientInterface $http,
        string $issuer,
        string $serverUrl,
        string $clientId,
        #[\SensitiveParameter]
        string $clientSecret,
    ): ProviderDirectories {
        if ($serverUrl === '') {
            return ProviderDirectories::none();
        }

        return self::of($http, KeycloakRealm::ofIssuer($issuer, $serverUrl, $clientId, $clientSecret));
    }
}
