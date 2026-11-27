<?php

namespace App\Services\Ksef;

use App\Exceptions\KsefException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Cienki klient KSeF API 2.0 — tylko endpointy potrzebne do logowania i pobierania faktur.
 *
 * Nie trzyma stanu: tokeny i środowisko przychodzą z {@see KsefAuthenticator}.
 */
class KsefClient
{
    public function __construct(private readonly string $environment)
    {
        if (! array_key_exists($environment, (array) config('ksef.environments'))) {
            throw KsefException::certificate("Nieznane środowisko KSeF: {$environment}.");
        }

        // ChronoLogic production → tylko api.ksef.mf.gov.pl (nie test/demo).
        \App\Models\KsefCredential::assertEnvironmentAllowed($environment);
    }

    public static function for(string $environment): static
    {
        return app(static::class, ['environment' => $environment]);
    }

    public function baseUrl(): string
    {
        return rtrim((string) config("ksef.environments.{$this->environment}.base_url"), '/');
    }

    /**
     * @return array{challenge: string, timestamp: string, timestampMs: int, clientIp?: string}
     */
    public function challenge(): array
    {
        return $this->send(fn () => $this->request()->post('/auth/challenge'))->json();
    }

    /**
     * @return array{referenceNumber: string, authenticationToken: array{token: string, validUntil: string}}
     */
    public function submitXadesSignature(string $signedXml): array
    {
        return $this->send(fn () => $this->request()
            ->withBody($signedXml, 'application/xml')
            ->post('/auth/xades-signature'))->json();
    }

    /**
     * @return array{status: array{code: int, description: string, details?: array<int, string>|null}}
     */
    public function authenticationStatus(string $referenceNumber, string $authenticationToken): array
    {
        return $this->send(fn () => $this->request($authenticationToken)
            ->get('/auth/rev2/'.rawurlencode($referenceNumber)))->json();
    }

    /**
     * @return array{accessToken: array{token: string, validUntil: string}, refreshToken: array{token: string, validUntil: string}}
     */
    public function redeemTokens(string $authenticationToken): array
    {
        return $this->send(fn () => $this->request($authenticationToken)->post('/auth/token/redeem'))->json();
    }

    /**
     * @return array{accessToken: array{token: string, validUntil: string}}
     */
    public function refreshAccessToken(string $refreshToken): array
    {
        return $this->send(fn () => $this->request($refreshToken)->post('/auth/token/refresh'))->json();
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{hasMore: bool, isTruncated: bool, permanentStorageHwmDate?: string|null, invoices: array<int, array<string, mixed>>}
     */
    public function queryInvoiceMetadata(string $accessToken, array $filters, int $pageOffset, int $pageSize): array
    {
        $query = http_build_query(['sortOrder' => 'Asc', 'pageOffset' => $pageOffset, 'pageSize' => $pageSize]);

        return $this->send(fn () => $this->request($accessToken)
            ->post('/invoices/query/metadata?'.$query, $filters))->json();
    }

    public function invoiceXml(string $accessToken, string $ksefNumber): string
    {
        return $this->send(fn () => $this->request($accessToken)
            ->accept('application/xml')
            ->get('/invoices/ksef/'.rawurlencode($ksefNumber)))->body();
    }

    private function request(?string $bearer = null): PendingRequest
    {
        $request = Http::baseUrl($this->baseUrl())
            ->acceptJson()
            ->withHeaders(['X-Error-Format' => 'problem-details'])
            ->timeout((int) config('ksef.http_timeout', 30));

        return $bearer !== null ? $request->withToken($bearer) : $request;
    }

    /**
     * @param  callable(): Response  $call
     */
    private function send(callable $call): Response
    {
        try {
            $response = $call();
        } catch (ConnectionException $e) {
            throw KsefException::transport($e->getMessage());
        }

        if ($response->successful()) {
            return $response;
        }

        $details = self::errorDetails($response);

        throw match ($response->status()) {
            429 => KsefException::rateLimited(self::retryAfter($response)),
            401, 403 => new KsefException(
                'KSeF odmówił dostępu (HTTP '.$response->status().'): '.$details,
                KsefException::KIND_UNAUTHORIZED,
                $response->status(),
            ),
            default => KsefException::requestFailed($response->status(), $details),
        };
    }

    private static function retryAfter(Response $response): ?int
    {
        $header = $response->header('Retry-After');

        return is_numeric($header) ? max(1, (int) $header) : null;
    }

    /**
     * KSeF zwraca błędy jako problem-details (`errors[]`, `detail`) albo w starszym
     * formacie `exception.exceptionDetailList[]` — zbieramy opis z obu.
     */
    private static function errorDetails(Response $response): string
    {
        $json = $response->json();
        if (! is_array($json)) {
            return mb_substr(trim($response->body()), 0, 300) ?: 'brak treści odpowiedzi';
        }

        $messages = [];
        foreach ((array) ($json['errors'] ?? []) as $error) {
            $messages[] = trim(($error['description'] ?? '').' '.implode(' ', (array) ($error['details'] ?? [])));
        }
        foreach ((array) ($json['exception']['exceptionDetailList'] ?? []) as $error) {
            $messages[] = trim(($error['exceptionDescription'] ?? '').' '.implode(' ', (array) ($error['details'] ?? [])));
        }
        foreach ((array) ($json['status']['details'] ?? []) as $detail) {
            $messages[] = (string) $detail;
        }
        if ($messages === [] && isset($json['detail'])) {
            $messages[] = (string) $json['detail'];
        }
        if ($messages === [] && isset($json['title'])) {
            $messages[] = (string) $json['title'];
        }

        return implode(' · ', array_filter($messages)) ?: 'brak opisu błędu';
    }
}
