<?php

namespace App\Mcp\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Passport\ClientRepository;

class RegisterOAuthClientController
{
    /**
     * Dynamic Client Registration (RFC 7591) dla klientów MCP.
     *
     * Laravel MCP woła Passport 13 (`createAuthorizationCodeGrantClient`).
     * Na Laravel 10 / Passport 11 mapujemy to na publicznego klienta PKCE.
     */
    public function __invoke(Request $request, ClientRepository $clients): JsonResponse
    {
        $validated = $request->validate([
            'redirect_uris' => ['required', 'array', 'min:1'],
            'redirect_uris.*' => ['required', 'url', function (string $attribute, mixed $value, \Closure $fail): void {
                if (! $this->redirectUriAllowed((string) $value)) {
                    $fail($attribute.' is not a permitted redirect domain.');
                }
            }],
        ]);

        $name = $request->input('client_name')
            ?: $request->input('name')
            ?: 'MCP Client';

        $client = $clients->create(
            null,
            $name,
            implode(',', $validated['redirect_uris']),
            null,
            false,
            false,
            false
        );

        return response()->json([
            'client_id' => (string) $client->getKey(),
            'client_name' => $client->name,
            'grant_types' => ['authorization_code', 'refresh_token'],
            'response_types' => ['code'],
            'redirect_uris' => explode(',', (string) $client->redirect),
            'scope' => 'mcp:use',
            'token_endpoint_auth_method' => 'none',
        ], 201);
    }

    protected function redirectUriAllowed(string $uri): bool
    {
        $parts = parse_url($uri);
        if (! is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            return false;
        }

        $scheme = strtolower((string) $parts['scheme']);
        $host = strtolower((string) $parts['host']);
        $local = app()->environment(['local', 'testing']);

        if ($scheme !== 'https') {
            $localHttp = $local && $scheme === 'http' && in_array($host, ['localhost', '127.0.0.1'], true);
            if (! $localHttp) {
                return false;
            }
        }

        if ($this->allowsAnyRedirect()) {
            return true;
        }

        foreach ($this->allowedHosts() as $allowedHost) {
            if ($host === $allowedHost) {
                return true;
            }
        }

        return false;
    }

    protected function allowsAnyRedirect(): bool
    {
        return app()->environment(['local', 'testing'])
            && in_array('*', config('mcp.redirect_domains', []), true);
    }

    /**
     * @return array<int, string>
     */
    protected function allowedHosts(): array
    {
        $domains = config('mcp.redirect_domains', []);
        if (! is_array($domains) || $domains === [] || in_array('*', $domains, true)) {
            $domains = config('mcp.default_redirect_domains', []);
        }

        $hosts = [];
        foreach ($domains as $domain) {
            $domain = trim((string) $domain);
            if ($domain === '' || $domain === '*') {
                continue;
            }

            $host = parse_url($domain, PHP_URL_HOST);
            if (! is_string($host) || $host === '') {
                $host = $domain;
            }

            $hosts[] = strtolower($host);
        }

        $appHost = parse_url((string) config('app.url'), PHP_URL_HOST);
        if (is_string($appHost) && $appHost !== '') {
            $hosts[] = strtolower($appHost);
        }

        return array_values(array_unique($hosts));
    }
}
