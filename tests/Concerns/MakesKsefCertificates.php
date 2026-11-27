<?php

namespace Tests\Concerns;

use App\Services\Ksef\KsefCertificate;

/**
 * Samopodpisane certyfikaty takie, jakie KSeF przyjmuje na środowisku testowym:
 * pieczęć spółki (organizationIdentifier VATPL-NIP) albo osoba (serialNumber TINPL-NIP).
 */
trait MakesKsefCertificates
{
    /**
     * @return array{certificate: string, key: string}
     */
    protected function makeCertificatePem(string $nip = '5265877635', string $keyType = 'rsa', ?string $passphrase = null): array
    {
        $key = openssl_pkey_new($keyType === 'ec'
            ? ['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']
            : ['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);

        $dn = $keyType === 'ec'
            ? ['countryName' => 'PL', 'givenName' => 'Jan', 'surname' => 'Testowy', 'commonName' => 'Jan Testowy', 'serialNumber' => "TINPL-{$nip}"]
            : ['countryName' => 'PL', 'organizationName' => 'Testowa Sp. z o.o.', 'commonName' => 'Testowa', 'organizationIdentifier' => "VATPL-{$nip}"];

        $csr = openssl_csr_new($dn, $key, ['digest_alg' => 'sha256']);
        $certificate = openssl_csr_sign($csr, null, $key, 30, ['digest_alg' => 'sha256'], random_int(1, PHP_INT_MAX));

        openssl_x509_export($certificate, $certificatePem);
        openssl_pkey_export($key, $keyPem, $passphrase);

        return ['certificate' => $certificatePem, 'key' => $keyPem];
    }

    protected function makeCertificate(string $nip = '5265877635', string $keyType = 'rsa'): KsefCertificate
    {
        $pem = $this->makeCertificatePem($nip, $keyType);

        return KsefCertificate::fromPem($pem['certificate'], $pem['key'], null);
    }
}
