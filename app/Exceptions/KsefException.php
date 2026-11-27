<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Błąd integracji z KSeF — certyfikat, uwierzytelnienie, odrzucone żądanie, limit.
 *
 * Komunikaty są po polsku, bo trafiają wprost do UI konfiguracji spółki i historii pobrań.
 */
class KsefException extends RuntimeException
{
    public const KIND_CERTIFICATE = 'certificate';

    public const KIND_AUTH = 'auth';

    public const KIND_UNAUTHORIZED = 'unauthorized';

    public const KIND_RATE_LIMIT = 'rate_limit';

    public const KIND_REQUEST = 'request';

    public const KIND_TRANSPORT = 'transport';

    public function __construct(
        string $message,
        public readonly string $kind = self::KIND_REQUEST,
        public readonly ?int $httpStatus = null,
        public readonly ?int $retryAfterSeconds = null,
    ) {
        parent::__construct($message);
    }

    public static function certificate(string $message): self
    {
        return new self($message, self::KIND_CERTIFICATE);
    }

    public static function notConfigured(string $companyName): self
    {
        return new self("Spółka {$companyName} nie ma skonfigurowanego certyfikatu KSeF.", self::KIND_CERTIFICATE);
    }

    public static function authRejected(int $code, string $description): self
    {
        return new self("KSeF odrzucił uwierzytelnienie (kod {$code}): {$description}", self::KIND_AUTH);
    }

    public static function authTimeout(int $seconds): self
    {
        return new self(
            "KSeF nie zakończył uwierzytelnienia w {$seconds} s. Przy certyfikacie kwalifikowanym weryfikacja u wystawcy (OCSP) bywa wolna — spróbuj ponownie za chwilę.",
            self::KIND_AUTH,
        );
    }

    public static function unauthorized(string $details): self
    {
        return new self("KSeF odmówił dostępu: {$details}", self::KIND_UNAUTHORIZED, 401);
    }

    public static function rateLimited(?int $retryAfterSeconds): self
    {
        $wait = $retryAfterSeconds !== null ? " Ponów za {$retryAfterSeconds} s." : '';

        return new self("Przekroczono limit zapytań KSeF dla tej spółki.{$wait}", self::KIND_RATE_LIMIT, 429, $retryAfterSeconds);
    }

    /**
     * Zatrzymanie przez nasz bufor ({@see \App\Services\Ksef\KsefRateBudget}) — do KSeF nic nie poszło.
     */
    public static function budgetExhausted(int $retryAfterSeconds): self
    {
        $minutes = max(1, (int) ceil($retryAfterSeconds / 60));

        return new self(
            "Wstrzymano zapytania do KSeF, żeby nie przekroczyć limitu dla tej spółki. Spróbuj za ok. {$minutes} min.",
            self::KIND_RATE_LIMIT,
            null,
            $retryAfterSeconds,
        );
    }

    public function isKsefThrottle(): bool
    {
        return $this->isRateLimit() && $this->httpStatus === 429;
    }

    public static function requestFailed(int $status, string $details): self
    {
        $details = mb_substr(trim($details), 0, 600);

        return new self("KSeF zwrócił błąd HTTP {$status}: {$details}", self::KIND_REQUEST, $status);
    }

    public static function transport(string $message): self
    {
        return new self("Nie udało się połączyć z KSeF: {$message}", self::KIND_TRANSPORT);
    }

    public function isRateLimit(): bool
    {
        return $this->kind === self::KIND_RATE_LIMIT;
    }
}
