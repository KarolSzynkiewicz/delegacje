<?php

namespace Tests\Unit;

use App\Exceptions\KsefException;
use App\Services\Ksef\KsefAuthenticator;
use App\Services\Ksef\KsefCertificate;
use App\Services\Ksef\XadesSigner;
use DOMDocument;
use DOMXPath;
use Tests\Concerns\MakesKsefCertificates;
use Tests\TestCase;

class KsefXadesSignerTest extends TestCase
{
    use MakesKsefCertificates;

    public function test_certificate_exposes_subject_identifier_for_seal_and_person(): void
    {
        $seal = $this->makeCertificate('5265877635', 'rsa');
        $this->assertSame(['type' => 'nip', 'value' => '5265877635'], $seal->subjectIdentifier());
        $this->assertSame('rsa', $seal->keyType());
        $this->assertSame(64, strlen($seal->fingerprintSha256()));
        $this->assertMatchesRegularExpression('/^\d+$/', $seal->serialNumberDecimal());

        $person = $this->makeCertificate('1234563218', 'ec');
        $this->assertSame(['type' => 'nip', 'value' => '1234563218'], $person->subjectIdentifier());
        $this->assertSame('ec', $person->keyType());
    }

    public function test_encrypted_private_key_requires_passphrase(): void
    {
        $pem = $this->makeCertificatePem(passphrase: 'tajne-haslo');

        $certificate = KsefCertificate::fromPem($pem['certificate'], $pem['key'], 'tajne-haslo');
        $this->assertStringNotContainsString('ENCRYPTED', $certificate->privateKeyPem);

        $this->expectException(KsefException::class);
        KsefCertificate::fromPem($pem['certificate'], $pem['key'], 'zle-haslo');
    }

    public function test_key_from_another_certificate_is_rejected(): void
    {
        $first = $this->makeCertificatePem();
        $second = $this->makeCertificatePem();

        $this->expectExceptionMessage('Klucz prywatny nie pasuje do certyfikatu.');
        KsefCertificate::fromPem($first['certificate'], $second['key'], null);
    }

    public function test_rsa_signature_is_valid_enveloped_xades(): void
    {
        $this->assertValidSignature($this->makeCertificate(keyType: 'rsa'));
    }

    public function test_ecdsa_signature_is_valid_enveloped_xades(): void
    {
        $this->assertValidSignature($this->makeCertificate(keyType: 'ec'));
    }

    /**
     * Weryfikacja niezależna od podpisującego: przeliczamy oba skróty i sprawdzamy
     * podpis SignedInfo kluczem publicznym z certyfikatu osadzonego w KeyInfo.
     */
    private function assertValidSignature(KsefCertificate $certificate): void
    {
        $request = app(KsefAuthenticator::class)->authTokenRequest(
            '20250604-CR-461EA5B000-537A6BA15D-D7',
            '5265877635',
            'certificateSubject',
        );

        $signed = (new XadesSigner)->sign($request, $certificate);

        $doc = new DOMDocument;
        $doc->loadXML($signed);
        $xpath = new DOMXPath($doc);
        $xpath->registerNamespace('ds', XadesSigner::NS_DS);
        $xpath->registerNamespace('xades', XadesSigner::NS_XADES);
        $xpath->registerNamespace('a', 'http://ksef.mf.gov.pl/auth/token/2.0');

        $this->assertSame('5265877635', $xpath->evaluate('string(/a:AuthTokenRequest/a:ContextIdentifier/a:Nip)'));

        $signature = $xpath->query('/a:AuthTokenRequest/ds:Signature')->item(0);
        $this->assertNotNull($signature, 'Podpis musi być otaczany (wewnątrz AuthTokenRequest).');

        $signedProperties = $xpath->query('//xades:SignedProperties[@Id="SignedProperties"]')->item(0);
        $this->assertSame(
            base64_encode(hash('sha256', $signedProperties->C14N(true, false), true)),
            $xpath->evaluate('string(//ds:Reference[@URI="#SignedProperties"]/ds:DigestValue)'),
        );
        $this->assertSame(
            base64_encode(hash('sha256', $certificate->der(), true)),
            $xpath->evaluate('string(//xades:CertDigest/ds:DigestValue)'),
        );

        $signedInfo = $xpath->query('//ds:SignedInfo')->item(0)->C14N(true, false);
        $signatureValue = base64_decode($xpath->evaluate('string(//ds:SignatureValue)'));
        $embedded = "-----BEGIN CERTIFICATE-----\n"
            .chunk_split($xpath->evaluate('string(//ds:X509Certificate)'), 64, "\n")
            ."-----END CERTIFICATE-----\n";

        $documentDigest = $xpath->evaluate('string(//ds:Reference[@URI=""]/ds:DigestValue)');
        $signature->parentNode->removeChild($signature);
        $this->assertSame(
            base64_encode(hash('sha256', $doc->documentElement->C14N(true, false), true)),
            $documentDigest,
        );

        if ($certificate->keyType() === 'ec') {
            $this->assertSame(64, strlen($signatureValue), 'ECDSA P-256 musi mieć postać R||S (2 × 32 bajty).');
            $signatureValue = $this->concatenatedToDer($signatureValue);
        }

        $this->assertSame(1, openssl_verify($signedInfo, $signatureValue, openssl_pkey_get_public($embedded), OPENSSL_ALGO_SHA256));
    }

    private function concatenatedToDer(string $raw): string
    {
        $integer = function (string $value): string {
            $value = ltrim($value, "\x00");
            if ($value === '' || (ord($value[0]) & 0x80)) {
                $value = "\x00".$value;
            }

            return "\x02".chr(strlen($value)).$value;
        };

        $body = $integer(substr($raw, 0, 32)).$integer(substr($raw, 32));

        return "\x30".chr(strlen($body)).$body;
    }
}
