<?php

namespace App\Services\Ksef;

use App\Exceptions\KsefException;
use DOMDocument;
use DOMElement;

/**
 * Podpis XAdES-BES (otaczany, enveloped) dokumentu AuthTokenRequest.
 *
 * KSeF nie przyjmuje podpisu zewnętrznego (detached). Kanonikalizacja exc-c14n,
 * skróty SHA-256; RSA podpisujemy PKCS#1 v1.5, ECDSA w formacie R||S (XMLDSIG 1.1).
 */
final class XadesSigner
{
    public const NS_DS = 'http://www.w3.org/2000/09/xmldsig#';

    public const NS_XADES = 'http://uri.etsi.org/01903/v1.3.2#';

    private const C14N_EXCLUSIVE = 'http://www.w3.org/2001/10/xml-exc-c14n#';

    private const DIGEST_SHA256 = 'http://www.w3.org/2001/04/xmlenc#sha256';

    private const SIGN_RSA_SHA256 = 'http://www.w3.org/2001/04/xmldsig-more#rsa-sha256';

    private const SIGN_ECDSA_SHA256 = 'http://www.w3.org/2001/04/xmldsig-more#ecdsa-sha256';

    private const SIGNATURE_ID = 'Signature';

    private const SIGNED_PROPERTIES_ID = 'SignedProperties';

    public function sign(string $xml, KsefCertificate $certificate, ?\DateTimeInterface $signingTime = null): string
    {
        $doc = new DOMDocument('1.0', 'UTF-8');
        if (! $doc->loadXML($xml)) {
            throw KsefException::certificate('Dokument do podpisu nie jest poprawnym XML.');
        }

        $root = $doc->documentElement;
        $documentDigest = $this->digest($root->C14N(true, false));

        $signature = $this->ds($doc, 'Signature');
        $signature->setAttribute('Id', self::SIGNATURE_ID);
        $root->appendChild($signature);

        $signedInfo = $signature->appendChild($this->ds($doc, 'SignedInfo'));
        $this->appendAlgorithm($doc, $signedInfo, 'CanonicalizationMethod', self::C14N_EXCLUSIVE);
        $this->appendAlgorithm($doc, $signedInfo, 'SignatureMethod', $this->signatureAlgorithm($certificate));

        $documentReference = $signedInfo->appendChild($this->ds($doc, 'Reference'));
        $documentReference->setAttribute('URI', '');
        $transforms = $documentReference->appendChild($this->ds($doc, 'Transforms'));
        $this->appendAlgorithm($doc, $transforms, 'Transform', 'http://www.w3.org/2000/09/xmldsig#enveloped-signature');
        $this->appendAlgorithm($doc, $transforms, 'Transform', self::C14N_EXCLUSIVE);
        $this->appendAlgorithm($doc, $documentReference, 'DigestMethod', self::DIGEST_SHA256);
        $documentReference->appendChild($this->ds($doc, 'DigestValue', $documentDigest));

        $propertiesReference = $signedInfo->appendChild($this->ds($doc, 'Reference'));
        $propertiesReference->setAttribute('Type', 'http://uri.etsi.org/01903#SignedProperties');
        $propertiesReference->setAttribute('URI', '#'.self::SIGNED_PROPERTIES_ID);
        $propertiesTransforms = $propertiesReference->appendChild($this->ds($doc, 'Transforms'));
        $this->appendAlgorithm($doc, $propertiesTransforms, 'Transform', self::C14N_EXCLUSIVE);
        $this->appendAlgorithm($doc, $propertiesReference, 'DigestMethod', self::DIGEST_SHA256);
        $propertiesDigest = $propertiesReference->appendChild($this->ds($doc, 'DigestValue'));

        $signatureValue = $signature->appendChild($this->ds($doc, 'SignatureValue'));

        $keyInfo = $signature->appendChild($this->ds($doc, 'KeyInfo'));
        $x509Data = $keyInfo->appendChild($this->ds($doc, 'X509Data'));
        $x509Data->appendChild($this->ds($doc, 'X509Certificate', base64_encode($certificate->der())));

        $object = $signature->appendChild($this->ds($doc, 'Object'));
        $signedProperties = $this->appendQualifyingProperties($doc, $object, $certificate, $signingTime);

        $propertiesDigest->textContent = $this->digest($signedProperties->C14N(true, false));
        $signatureValue->textContent = $this->signValue($signedInfo->C14N(true, false), $certificate);

        return $doc->saveXML();
    }

    private function appendQualifyingProperties(
        DOMDocument $doc,
        DOMElement $object,
        KsefCertificate $certificate,
        ?\DateTimeInterface $signingTime,
    ): DOMElement {
        $qualifying = $object->appendChild($this->xades($doc, 'QualifyingProperties'));
        $qualifying->setAttribute('Target', '#'.self::SIGNATURE_ID);

        $signedProperties = $qualifying->appendChild($this->xades($doc, 'SignedProperties'));
        $signedProperties->setAttribute('Id', self::SIGNED_PROPERTIES_ID);
        $signedProperties->setIdAttribute('Id', true);

        $signatureProperties = $signedProperties->appendChild($this->xades($doc, 'SignedSignatureProperties'));

        $time = $signingTime !== null
            ? \DateTimeImmutable::createFromInterface($signingTime)
            : new \DateTimeImmutable('now');
        $signatureProperties->appendChild($this->xades(
            $doc,
            'SigningTime',
            $time->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z'),
        ));

        $cert = $signatureProperties
            ->appendChild($this->xades($doc, 'SigningCertificate'))
            ->appendChild($this->xades($doc, 'Cert'));

        $certDigest = $cert->appendChild($this->xades($doc, 'CertDigest'));
        $this->appendAlgorithm($doc, $certDigest, 'DigestMethod', self::DIGEST_SHA256);
        $certDigest->appendChild($this->ds($doc, 'DigestValue', $this->digest($certificate->der())));

        $issuerSerial = $cert->appendChild($this->xades($doc, 'IssuerSerial'));
        $issuerSerial->appendChild($this->ds($doc, 'X509IssuerName', $certificate->issuerName()));
        $issuerSerial->appendChild($this->ds($doc, 'X509SerialNumber', $certificate->serialNumberDecimal()));

        return $signedProperties;
    }

    private function signatureAlgorithm(KsefCertificate $certificate): string
    {
        return $certificate->keyType() === 'ec' ? self::SIGN_ECDSA_SHA256 : self::SIGN_RSA_SHA256;
    }

    private function signValue(string $canonicalSignedInfo, KsefCertificate $certificate): string
    {
        $raw = '';
        if (! openssl_sign($canonicalSignedInfo, $raw, $certificate->privateKey(), OPENSSL_ALGO_SHA256)) {
            throw KsefException::certificate('Nie udało się podpisać żądania kluczem prywatnym: '.(openssl_error_string() ?: 'nieznany błąd'));
        }

        if ($certificate->keyType() === 'ec') {
            $raw = self::derEcdsaToConcatenated($raw, intdiv($certificate->keyBits() + 7, 8));
        }

        return base64_encode($raw);
    }

    /**
     * openssl_sign zwraca ECDSA jako DER SEQUENCE { INTEGER r, INTEGER s },
     * a XMLDSIG wymaga r i s dopełnionych do długości krzywej i sklejonych.
     */
    public static function derEcdsaToConcatenated(string $der, int $partLength): string
    {
        $offset = 2;
        if ((ord($der[1]) & 0x80) !== 0) {
            $offset += ord($der[1]) & 0x7F;
        }

        $parts = [];
        for ($i = 0; $i < 2; $i++) {
            if (ord($der[$offset]) !== 0x02) {
                throw KsefException::certificate('Nieoczekiwany format podpisu ECDSA.');
            }
            $length = ord($der[$offset + 1]);
            $value = ltrim(substr($der, $offset + 2, $length), "\x00");
            $parts[] = str_pad($value, $partLength, "\x00", STR_PAD_LEFT);
            $offset += 2 + $length;
        }

        return $parts[0].$parts[1];
    }

    private function digest(string $data): string
    {
        return base64_encode(hash('sha256', $data, true));
    }

    private function appendAlgorithm(DOMDocument $doc, DOMElement $parent, string $name, string $algorithm): void
    {
        $element = $this->ds($doc, $name);
        $element->setAttribute('Algorithm', $algorithm);
        $parent->appendChild($element);
    }

    private function ds(DOMDocument $doc, string $name, ?string $text = null): DOMElement
    {
        $element = $doc->createElementNS(self::NS_DS, 'ds:'.$name);
        if ($text !== null) {
            $element->appendChild($doc->createTextNode($text));
        }

        return $element;
    }

    private function xades(DOMDocument $doc, string $name, ?string $text = null): DOMElement
    {
        $element = $doc->createElementNS(self::NS_XADES, 'xades:'.$name);
        if ($text !== null) {
            $element->appendChild($doc->createTextNode($text));
        }

        return $element;
    }
}
