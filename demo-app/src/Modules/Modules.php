<?php

declare(strict_types=1);

namespace ArchIM\DemoApp\Modules;

use ArchIM\DemoApp\SignIn\Tokens;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * The modules' HTTP APIs, called as any client calls them (ADR 0019), with the access token of the person signed in:
 * each module checks its own audience among those of the token, and decides from the person's account in Access what
 * they may do. A module is reached at the address the demo is configured with.
 */
final readonly class Modules
{
    /** @param array<string, string> $addresses module => the base address of its API */
    public function __construct(
        private HttpClientInterface $http,
        private Tokens $tokens,
        private array $addresses,
    ) {}

    /**
     * The JSON a module answers a GET with.
     *
     * @param array<string, scalar> $query
     *
     * @return array<string, mixed>
     *
     * @throws ModuleRefused when the module answers an error
     */
    public function get(string $module, string $path, array $query = []): array
    {
        $address = $this->addresses[$module] ?? throw new \LogicException(\sprintf('The demo knows no address of %s', $module));
        $response = $this->http->request('GET', rtrim($address, '/') . $path, [
            'auth_bearer' => $this->tokens->accessToken(),
            'headers' => ['Accept' => 'application/json'],
            'query' => $query,
        ]);
        $status = $response->getStatusCode();
        $body = json_decode($response->getContent(false), true);
        if ($status >= 400) {
            throw new ModuleRefused($module, $status, \is_array($body) ? $body : []);
        }
        if (!\is_array($body)) {
            throw new \UnexpectedValueException(\sprintf('%s answered no JSON object at %s', $module, $path));
        }

        return $body;
    }
}
