<?php

declare(strict_types=1);

namespace ArchIM\DemoApp\Modules;

use ArchIM\DemoApp\SignIn\SignInRequired;
use ArchIM\DemoApp\SignIn\Tokens;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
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
     * @throws ModuleRefused     when the module answers an error
     * @throws ModuleUnreachable when it cannot be reached
     * @throws SignInRequired    when it does not accept the access token
     */
    public function get(string $module, string $path, array $query = []): array
    {
        return $this->call('GET', $module, $path, ['query' => $query]);
    }

    /**
     * The JSON a module answers a PUT of a resource with: the resource as it is now, nothing for `204 No Content`.
     *
     * @param array<string, mixed> $resource
     *
     * @return array<string, mixed>
     *
     * @throws ModuleRefused     when the module answers an error
     * @throws ModuleUnreachable when it cannot be reached
     * @throws SignInRequired    when it does not accept the access token
     */
    public function put(string $module, string $path, array $resource): array
    {
        return $this->call('PUT', $module, $path, ['json' => $resource]);
    }

    /**
     * The JSON a module answers a POST of a request with.
     *
     * @param array<string, mixed> $request
     *
     * @return array<string, mixed>
     *
     * @throws ModuleRefused     when the module answers an error
     * @throws ModuleUnreachable when it cannot be reached
     * @throws SignInRequired    when it does not accept the access token
     */
    public function post(string $module, string $path, array $request): array
    {
        return $this->call('POST', $module, $path, ['json' => $request]);
    }

    /**
     * What a module answers a DELETE with: nothing for `204 No Content`, as a retraction or a withdrawal answers.
     *
     * @return array<string, mixed>
     *
     * @throws ModuleRefused     when the module answers an error
     * @throws ModuleUnreachable when it cannot be reached
     * @throws SignInRequired    when it does not accept the access token
     */
    public function delete(string $module, string $path): array
    {
        return $this->call('DELETE', $module, $path, []);
    }

    /**
     * @param array<string, mixed> $options
     *
     * @return array<string, mixed>
     */
    private function call(string $method, string $module, string $path, array $options): array
    {
        $address = $this->addresses[$module] ?? throw new \LogicException(\sprintf('The demo knows no address of %s', $module));
        try {
            $response = $this->http->request($method, rtrim($address, '/') . $path, [
                'auth_bearer' => $this->tokens->accessToken(),
                'headers' => ['Accept' => 'application/json'],
                ...$options,
            ]);
            $status = $response->getStatusCode();
            $content = $response->getContent(false);
        } catch (TransportExceptionInterface $unreachable) {
            throw new ModuleUnreachable($module, $unreachable);
        }
        if ($status === 401) {
            // the module did not accept the access token (the session ended at the provider, another issuer): the
            // person signs in again
            $this->tokens->forget();

            throw new SignInRequired(\sprintf('%s did not accept the access token', $module));
        }
        if ($status === 204) {
            return [];
        }
        $body = json_decode($content, true);
        if ($status >= 400) {
            throw new ModuleRefused($module, $status, \is_array($body) ? $body : []);
        }
        if (!\is_array($body)) {
            throw new \UnexpectedValueException(\sprintf('%s answered no JSON object at %s %s', $module, $method, $path));
        }

        return $body;
    }
}
