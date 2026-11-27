<?php

namespace App\Services\Ksef;

use App\Exceptions\KsefException;
use App\Models\KsefCredential;
use Carbon\CarbonImmutable;
use DOMDocument;
use Illuminate\Support\Facades\Cache;

/**
 * Token dostępowy KSeF dla spółki: z zapisu, z odświeżenia albo z pełnego logowania XAdES.
 *
 * Kontekstem logowania jest zawsze NIP spółki, do której należy certyfikat.
 * Tokeny zapisujemy zaszyfrowane na {@see KsefCredential}, więc kolejne pobrania
 * w ciągu ~7 dni (ważność refresh tokena) nie podpisują nic od nowa.
 */
class KsefAuthenticator
{
    private const NS_AUTH = 'http://ksef.mf.gov.pl/auth/token/2.0';

    /** Zapas, żeby token nie wygasł w trakcie serii zapytań. */
    private const EXPIRY_MARGIN_SECONDS = 90;

    private const STATUS_IN_PROGRESS = 100;

    private const STATUS_SUCCESS = 200;

    public function __construct(private readonly XadesSigner $signer) {}

    public function accessToken(KsefCredential $credential): string
    {
        if ($this->isValid($credential->access_token, $credential->access_token_expires_at)) {
            return (string) $credential->access_token;
        }

        return Cache::lock("ksef-auth:{$credential->company_id}", 120)->block(60, function () use ($credential) {
            $credential->refresh();

            if ($this->isValid($credential->access_token, $credential->access_token_expires_at)) {
                return (string) $credential->access_token;
            }

            if ($this->isValid($credential->refresh_token, $credential->refresh_token_expires_at)) {
                try {
                    return $this->refreshAccessToken($credential);
                } catch (KsefException $e) {
                    if ($e->isRateLimit()) {
                        throw $e;
                    }
                    // Sesja unieważniona po stronie KSeF — logujemy się od nowa certyfikatem.
                }
            }

            return $this->authenticate($credential);
        });
    }

    /**
     * Pełne logowanie certyfikatem z pominięciem zapisanych tokenów — „Sprawdź połączenie”.
     */
    public function authenticate(KsefCredential $credential): string
    {
        $credential->loadMissing('company');
        $nip = preg_replace('/\D/', '', (string) $credential->company?->nip);
        if (strlen($nip) !== 10) {
            throw KsefException::certificate('Spółka nie ma poprawnego 10-cyfrowego NIP — to on jest kontekstem logowania do KSeF.');
        }

        try {
            $client = KsefClient::for($credential->environment);
            $challenge = $client->challenge();

            $signed = $this->signer->sign(
                $this->authTokenRequest($challenge['challenge'], $nip, $credential->subject_identifier_type ?? KsefCredential::SUBJECT_CERTIFICATE),
                $credential->signingCertificate(),
            );

            $init = $client->submitXadesSignature($signed);
            $authenticationToken = $init['authenticationToken']['token'];

            $this->waitForAuthentication($client, $init['referenceNumber'], $authenticationToken);

            $tokens = $client->redeemTokens($authenticationToken);
        } catch (KsefException $e) {
            $this->markError($credential, $e);

            throw $e;
        }

        $credential->forceFill([
            'access_token' => $tokens['accessToken']['token'],
            'access_token_expires_at' => CarbonImmutable::parse($tokens['accessToken']['validUntil']),
            'refresh_token' => $tokens['refreshToken']['token'],
            'refresh_token_expires_at' => CarbonImmutable::parse($tokens['refreshToken']['validUntil']),
            'status' => KsefCredential::STATUS_CONNECTED,
            'last_verified_at' => now(),
            'last_error' => null,
        ])->save();

        return $tokens['accessToken']['token'];
    }

    /**
     * Po 401 w trakcie pobierania: token unieważniony wcześniej, niż wynikało z `validUntil`.
     */
    public function invalidateAccessToken(KsefCredential $credential): void
    {
        $credential->forceFill(['access_token' => null, 'access_token_expires_at' => null])->save();
    }

    public function authTokenRequest(string $challenge, string $nip, string $subjectIdentifierType): string
    {
        $doc = new DOMDocument('1.0', 'UTF-8');
        $root = $doc->appendChild($doc->createElementNS(self::NS_AUTH, 'AuthTokenRequest'));
        $root->appendChild($doc->createElementNS(self::NS_AUTH, 'Challenge', $challenge));
        $context = $root->appendChild($doc->createElementNS(self::NS_AUTH, 'ContextIdentifier'));
        $context->appendChild($doc->createElementNS(self::NS_AUTH, 'Nip', $nip));
        $root->appendChild($doc->createElementNS(self::NS_AUTH, 'SubjectIdentifierType', $subjectIdentifierType));

        return $doc->saveXML();
    }

    private function refreshAccessToken(KsefCredential $credential): string
    {
        $response = KsefClient::for($credential->environment)->refreshAccessToken((string) $credential->refresh_token);

        $credential->forceFill([
            'access_token' => $response['accessToken']['token'],
            'access_token_expires_at' => CarbonImmutable::parse($response['accessToken']['validUntil']),
        ])->save();

        return $response['accessToken']['token'];
    }

    private function waitForAuthentication(KsefClient $client, string $referenceNumber, string $authenticationToken): void
    {
        $timeout = (int) config('ksef.auth_poll_timeout_seconds', 45);
        $intervalMs = max(100, (int) config('ksef.auth_poll_interval_ms', 1000));
        $deadline = microtime(true) + $timeout;

        while (true) {
            $status = $client->authenticationStatus($referenceNumber, $authenticationToken)['status'] ?? [];
            $code = (int) ($status['code'] ?? 0);

            if ($code === self::STATUS_SUCCESS) {
                return;
            }

            if ($code !== self::STATUS_IN_PROGRESS) {
                $description = trim(($status['description'] ?? 'nieznany błąd').' '.implode(' ', (array) ($status['details'] ?? [])));

                throw KsefException::authRejected($code, $description);
            }

            if (microtime(true) >= $deadline) {
                throw KsefException::authTimeout($timeout);
            }

            usleep($intervalMs * 1000);
        }
    }

    private function markError(KsefCredential $credential, KsefException $e): void
    {
        $attributes = ['last_error' => $e->getMessage()];

        if ($e->isKsefThrottle()) {
            $attributes['throttled_until'] = now()->addSeconds($e->retryAfterSeconds ?? 60);
        } elseif (! $e->isRateLimit()) {
            $attributes['status'] = KsefCredential::STATUS_ERROR;
        }

        $credential->forceFill($attributes)->save();
    }

    private function isValid(?string $token, ?\DateTimeInterface $expiresAt): bool
    {
        return filled($token)
            && $expiresAt !== null
            && CarbonImmutable::instance($expiresAt)->subSeconds(self::EXPIRY_MARGIN_SECONDS)->isFuture();
    }
}
