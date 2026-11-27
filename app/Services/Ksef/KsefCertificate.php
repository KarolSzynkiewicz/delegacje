<?php

namespace App\Services\Ksef;

use App\Exceptions\KsefException;
use Carbon\CarbonImmutable;
use OpenSSLAsymmetricKey;

/**
 * Certyfikat z kluczem prywatnym do podpisu XAdES żądania uwierzytelnienia w KSeF.
 *
 * Przyjmuje plik .p12/.pfx albo parę PEM (certyfikat + klucz, np. certyfikat KSeF
 * pobrany z Aplikacji Podatnika). Klucz trzymamy odszyfrowany w PEM — w bazie leży
 * pod castem `encrypted`, więc hasło do klucza nie musi być przechowywane osobno.
 */
final class KsefCertificate
{
    /** @var array<string, mixed> */
    private array $parsed;

    private function __construct(
        public readonly string $certificatePem,
        public readonly string $privateKeyPem,
    ) {
        $parsed = openssl_x509_parse($certificatePem, true);
        if ($parsed === false) {
            throw KsefException::certificate('Nie udało się odczytać certyfikatu (oczekiwany format X.509 PEM lub DER).');
        }

        $this->parsed = $parsed;
    }

    public static function fromStored(string $certificatePem, string $privateKeyPem): self
    {
        return new self($certificatePem, $privateKeyPem);
    }

    public static function fromPkcs12(string $content, string $password): self
    {
        $bag = [];
        if (! openssl_pkcs12_read($content, $bag, $password)) {
            throw KsefException::certificate(
                'Nie udało się otworzyć pliku .p12/.pfx. Sprawdź hasło. Starsze pliki (szyfrowanie RC2/3DES) '
                .'trzeba przekonwertować do PEM: openssl pkcs12 -legacy -in plik.p12 -out cert.pem -nokeys oraz -nocerts -nodes.'
            );
        }

        if (empty($bag['cert']) || empty($bag['pkey'])) {
            throw KsefException::certificate('Plik .p12/.pfx nie zawiera certyfikatu razem z kluczem prywatnym.');
        }

        return self::fromPem($bag['cert'], $bag['pkey'], null);
    }

    public static function fromPem(string $certificate, string $privateKey, ?string $passphrase): self
    {
        $certificatePem = self::normalizeCertificate($certificate);

        $key = openssl_pkey_get_private($privateKey, $passphrase ?? '');
        if ($key === false) {
            throw KsefException::certificate('Nie udało się odczytać klucza prywatnego. Sprawdź plik i hasło do klucza.');
        }

        $exported = '';
        if (! openssl_pkey_export($key, $exported)) {
            throw KsefException::certificate('Nie udało się przygotować klucza prywatnego do zapisu.');
        }

        $instance = new self($certificatePem, $exported);
        $instance->assertUsable();

        return $instance;
    }

    /**
     * Sprawdzenia, które da się zrobić lokalnie — reszty (uprawnienia do kontekstu,
     * status u wystawcy) dowiemy się dopiero przy uwierzytelnieniu w KSeF.
     */
    public function assertUsable(): void
    {
        if (! openssl_x509_check_private_key($this->certificatePem, $this->privateKey())) {
            throw KsefException::certificate('Klucz prywatny nie pasuje do certyfikatu.');
        }

        if ($this->validTo()->isPast()) {
            throw KsefException::certificate('Certyfikat wygasł '.$this->validTo()->format('Y-m-d').'.');
        }

        $type = $this->keyType();
        $bits = $this->keyBits();
        if ($type === 'rsa' && $bits < 2048) {
            throw KsefException::certificate("Klucz RSA ma {$bits} bitów — KSeF wymaga co najmniej 2048.");
        }
        if ($type === 'ec' && $bits < 256) {
            throw KsefException::certificate("Krzywa EC ma {$bits} bitów — KSeF wymaga co najmniej 256.");
        }
        if (! in_array($type, ['rsa', 'ec'], true)) {
            throw KsefException::certificate('Obsługiwane są wyłącznie klucze RSA i EC (ECDSA).');
        }
    }

    public function privateKey(): OpenSSLAsymmetricKey
    {
        $key = openssl_pkey_get_private($this->privateKeyPem);
        if ($key === false) {
            throw KsefException::certificate('Zapisany klucz prywatny jest uszkodzony.');
        }

        return $key;
    }

    public function der(): string
    {
        $body = preg_replace('/-----(BEGIN|END) CERTIFICATE-----|\s+/', '', $this->certificatePem);

        return base64_decode((string) $body, true) ?: '';
    }

    public function fingerprintSha256(): string
    {
        return strtoupper(hash('sha256', $this->der()));
    }

    public function keyType(): string
    {
        return match (openssl_pkey_get_details($this->privateKey())['type'] ?? null) {
            OPENSSL_KEYTYPE_RSA => 'rsa',
            OPENSSL_KEYTYPE_EC => 'ec',
            default => 'other',
        };
    }

    public function keyBits(): int
    {
        return (int) (openssl_pkey_get_details($this->privateKey())['bits'] ?? 0);
    }

    public function validFrom(): CarbonImmutable
    {
        return CarbonImmutable::createFromTimestampUTC((int) $this->parsed['validFrom_time_t']);
    }

    public function validTo(): CarbonImmutable
    {
        return CarbonImmutable::createFromTimestampUTC((int) $this->parsed['validTo_time_t']);
    }

    public function commonName(): ?string
    {
        return $this->subjectValue('CN');
    }

    /**
     * Identyfikator podmiotu tak, jak rozpozna go KSeF przy `certificateSubject`:
     * NIP/PESEL z serialNumber (osoba) albo NIP z organizationIdentifier (pieczęć).
     *
     * @return array{type: 'nip'|'pesel', value: string}|null
     */
    public function subjectIdentifier(): ?array
    {
        $serial = (string) $this->subjectValue('serialNumber');
        if (preg_match('/(PNOPL|PESEL).*?(\d{11})/', $serial, $m)) {
            return ['type' => 'pesel', 'value' => $m[2]];
        }
        if (preg_match('/(TINPL|NIP).*?(\d{10})/', $serial, $m)) {
            return ['type' => 'nip', 'value' => $m[2]];
        }

        $organization = (string) ($this->subjectValue('organizationIdentifier') ?? $this->subjectValue('2.5.4.97'));
        if (preg_match('/VATPL.*?(\d{10})/', $organization, $m)) {
            return ['type' => 'nip', 'value' => $m[1]];
        }

        return null;
    }

    /**
     * Nazwa wystawcy w kolejności RFC 4514 (od najbardziej szczegółowego RDN).
     */
    public function issuerName(): string
    {
        $parts = [];
        foreach ((array) ($this->parsed['issuer'] ?? []) as $attribute => $values) {
            foreach ((array) $values as $value) {
                $parts[] = $attribute.'='.addcslashes((string) $value, ',+"\\<>;=');
            }
        }

        return implode(', ', array_reverse($parts));
    }

    public function serialNumberDecimal(): string
    {
        $hex = (string) ($this->parsed['serialNumberHex'] ?? '');
        if ($hex === '') {
            return (string) ($this->parsed['serialNumber'] ?? '0');
        }

        return self::hexToDecimal($hex);
    }

    private function subjectValue(string $attribute): ?string
    {
        $value = $this->parsed['subject'][$attribute] ?? null;
        if (is_array($value)) {
            $value = $value[0] ?? null;
        }

        return $value === null ? null : (string) $value;
    }

    private static function normalizeCertificate(string $certificate): string
    {
        $certificate = trim($certificate);
        if (! str_contains($certificate, '-----BEGIN CERTIFICATE-----')) {
            $certificate = "-----BEGIN CERTIFICATE-----\n"
                .chunk_split(base64_encode($certificate), 64, "\n")
                .'-----END CERTIFICATE-----';
        }

        $resource = openssl_x509_read($certificate);
        $out = '';
        if ($resource === false || ! openssl_x509_export($resource, $out)) {
            throw KsefException::certificate('Nie udało się odczytać certyfikatu (oczekiwany format X.509 PEM lub DER).');
        }

        return $out;
    }

    /**
     * Numery seryjne certyfikatów mają do 20 bajtów — poza zakresem int, bez wymagania bcmath/gmp.
     */
    private static function hexToDecimal(string $hex): string
    {
        $digits = [0];
        foreach (str_split(strtolower(ltrim($hex, '0')) ?: '0') as $char) {
            $carry = hexdec($char);
            for ($i = 0, $n = count($digits); $i < $n; $i++) {
                $value = $digits[$i] * 16 + $carry;
                $digits[$i] = $value % 10;
                $carry = intdiv($value, 10);
            }
            while ($carry > 0) {
                $digits[] = $carry % 10;
                $carry = intdiv($carry, 10);
            }
        }

        return implode('', array_reverse($digits));
    }
}
