<?php

namespace App\Models;

use App\Services\Ksef\KsefCertificate;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Dostęp spółki do KSeF: certyfikat z kluczem do podpisu XAdES oraz bieżące tokeny.
 *
 * Jedna spółka = jeden kontekst KSeF (jej NIP) = jeden wpis. Zmiana środowiska
 * albo certyfikatu unieważnia zapisane tokeny.
 */
class KsefCredential extends Model
{
    public const STATUS_UNVERIFIED = 'unverified';

    public const STATUS_CONNECTED = 'connected';

    public const STATUS_ERROR = 'error';

    public const SUBJECT_CERTIFICATE = 'certificateSubject';

    public const SUBJECT_FINGERPRINT = 'certificateFingerprint';

    protected $fillable = [
        'company_id',
        'environment',
        'subject_identifier_type',
        'certificate',
        'private_key',
        'certificate_fingerprint',
        'certificate_common_name',
        'certificate_identifier',
        'certificate_issuer',
        'certificate_valid_from',
        'certificate_valid_to',
        'access_token',
        'access_token_expires_at',
        'refresh_token',
        'refresh_token_expires_at',
        'status',
        'last_verified_at',
        'last_error',
        'throttled_until',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'certificate' => 'encrypted',
        'private_key' => 'encrypted',
        'access_token' => 'encrypted',
        'refresh_token' => 'encrypted',
        'certificate_valid_from' => 'datetime',
        'certificate_valid_to' => 'datetime',
        'access_token_expires_at' => 'datetime',
        'refresh_token_expires_at' => 'datetime',
        'last_verified_at' => 'datetime',
        'throttled_until' => 'datetime',
    ];

    /**
     * Klucz i tokeny nie mogą wyciec przez toArray(), JSON API ani logi wyjątków.
     *
     * @var array<int, string>
     */
    protected $hidden = ['certificate', 'private_key', 'access_token', 'refresh_token'];

    /**
     * Etykiety wszystkich znanych środowisk KSeF (filtry, badge, historia).
     *
     * @return array<string, string>
     */
    public static function environmentLabels(): array
    {
        return collect((array) config('ksef.environments'))
            ->map(fn (array $env) => (string) $env['label'])
            ->all();
    }

    /**
     * Środowiska do wyboru przy konfiguracji spółki.
     * Na ChronoLogic production (APP_ENV=production) tylko produkcyjne API KSeF.
     *
     * @return array<string, string>
     */
    public static function selectableEnvironmentOptions(): array
    {
        $labels = self::environmentLabels();

        if (app()->isProduction()) {
            return array_intersect_key($labels, ['prod' => true]);
        }

        return $labels;
    }

    /**
     * @deprecated Używaj {@see selectableEnvironmentOptions()} albo {@see environmentLabels()}.
     *
     * @return array<string, string>
     */
    public static function environmentOptions(): array
    {
        return self::selectableEnvironmentOptions();
    }

    public static function defaultEnvironment(): string
    {
        return app()->isProduction() ? 'prod' : 'test';
    }

    public static function isEnvironmentAllowed(string $environment): bool
    {
        return array_key_exists($environment, self::selectableEnvironmentOptions());
    }

    public static function assertEnvironmentAllowed(string $environment): void
    {
        if (self::isEnvironmentAllowed($environment)) {
            return;
        }

        throw \App\Exceptions\KsefException::certificate(
            'Na środowisku produkcyjnym ChronoLogic dozwolone jest tylko produkcyjne API KSeF (api.ksef.mf.gov.pl). '
            .'Test i demo są dostępne wyłącznie poza produkcją aplikacji.'
        );
    }

    public function taxpayerAppUrl(): ?string
    {
        $url = config("ksef.environments.{$this->environment}.taxpayer_app_url");

        return is_string($url) && $url !== '' ? $url : null;
    }

    /**
     * @return array<string, string>
     */
    public static function subjectIdentifierOptions(): array
    {
        return [
            self::SUBJECT_CERTIFICATE => 'Dane z certyfikatu (NIP / PESEL)',
            self::SUBJECT_FINGERPRINT => 'Odcisk certyfikatu (SHA-256)',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function signingCertificate(): KsefCertificate
    {
        return KsefCertificate::fromStored((string) $this->certificate, (string) $this->private_key);
    }

    /**
     * Dane opisowe certyfikatu do kolumn jawnych (bez klucza) — do wyświetlenia i alertów o wygaśnięciu.
     *
     * @return array<string, mixed>
     */
    public static function certificateAttributes(KsefCertificate $certificate): array
    {
        $identifier = $certificate->subjectIdentifier();

        return [
            'certificate' => $certificate->certificatePem,
            'private_key' => $certificate->privateKeyPem,
            'certificate_fingerprint' => $certificate->fingerprintSha256(),
            'certificate_common_name' => mb_substr((string) $certificate->commonName(), 0, 255) ?: null,
            'certificate_identifier' => $identifier ? strtoupper($identifier['type']).' '.$identifier['value'] : null,
            'certificate_issuer' => mb_substr($certificate->issuerName(), 0, 512) ?: null,
            'certificate_valid_from' => $certificate->validFrom(),
            'certificate_valid_to' => $certificate->validTo(),
        ];
    }

    public function environmentLabel(): string
    {
        return self::environmentLabels()[$this->environment] ?? $this->environment;
    }

    public function isProduction(): bool
    {
        return $this->environment === 'prod';
    }

    public function isThrottled(): bool
    {
        return $this->throttled_until !== null && $this->throttled_until->isFuture();
    }

    public function certificateExpiresSoon(int $days = 30): bool
    {
        return $this->certificate_valid_to !== null
            && $this->certificate_valid_to->isBefore(now()->addDays($days));
    }

    public function forgetTokens(): void
    {
        $this->forceFill([
            'access_token' => null,
            'access_token_expires_at' => null,
            'refresh_token' => null,
            'refresh_token_expires_at' => null,
        ]);
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_CONNECTED => 'Połączono',
            self::STATUS_ERROR => 'Błąd',
            default => 'Niesprawdzone',
        };
    }

    public function statusBadgeVariant(): string
    {
        return match ($this->status) {
            self::STATUS_CONNECTED => 'success',
            self::STATUS_ERROR => 'danger',
            default => 'secondary',
        };
    }
}
