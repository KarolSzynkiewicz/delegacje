<?php

namespace App\Services\Bank;

use InvalidArgumentException;

/**
 * Rozpoznaje format wyciągu: MT940, CSV (BPN/Qonto/SG) oraz PDF (CA/Qonto/mBank/BPN).
 */
class BankStatementDetector
{
    public const FORMAT_MT940 = 'mt940';

    public const FORMAT_BPN_CSV = 'bpn_csv';

    public const FORMAT_QONTO_CSV = 'qonto_csv';

    public const FORMAT_SG_CSV = 'sg_csv';

    public const FORMAT_CA_PDF = 'ca_pdf';

    public const FORMAT_QONTO_PDF = 'qonto_pdf';

    public const FORMAT_MBANK_PDF = 'mbank_pdf';

    public const FORMAT_BPN_PDF = 'bpn_pdf';

    public const FORMAT_SG_PDF = 'sg_pdf';

    public const FORMAT_WISE_PDF = 'wise_pdf';

    public const FORMAT_BNP_PDF = 'bnp_pdf';

    public const FORMAT_REVOLUT_PDF = 'revolut_pdf';

    public function __construct(
        private readonly PdfTextExtractor $pdfExtractor = new PdfTextExtractor,
    ) {}

    public function detect(string $content): string
    {
        if ($content === '') {
            throw new InvalidArgumentException('Plik wyciągu jest pusty.');
        }

        if ($this->pdfExtractor->isPdf($content)) {
            return $this->detectPdf($content);
        }

        $sample = $this->sample($content);
        if ($sample === '') {
            throw new InvalidArgumentException('Plik wyciągu jest pusty.');
        }

        if ($this->looksLikeMt940($sample)) {
            return self::FORMAT_MT940;
        }

        if ($this->looksLikeBanquePopulaireNordCsv($sample)) {
            return self::FORMAT_BPN_CSV;
        }

        if ($this->looksLikeQontoCsv($sample)) {
            return self::FORMAT_QONTO_CSV;
        }

        if ($this->looksLikeSocieteGeneraleCsv($sample)) {
            return self::FORMAT_SG_CSV;
        }

        throw new InvalidArgumentException(
            'Nieobsługiwany format. Wgraj MT940, CSV (BPN / Qonto / SG) albo PDF (Credit Agricole / Qonto / mBank / BPN).'
        );
    }

    private function detectPdf(string $binary): string
    {
        $text = $this->pdfExtractor->extract($binary);
        $head = mb_substr($text, 0, 4000);

        if (stripos($head, 'Credit Agricole') !== false
            || (stripos($text, 'Podsumowanie stanu konta') !== false
                && stripos($text, 'Opis operacji:') !== false)) {
            return self::FORMAT_CA_PDF;
        }

        if (stripos($head, 'mBank') !== false
            || stripos($text, 'Elektroniczne zestawienie operacji') !== false) {
            return self::FORMAT_MBANK_PDF;
        }

        if (stripos($text, 'QNTO') !== false
            || (stripos($text, 'Relevés de compte') !== false && stripos($text, 'Qonto') !== false)
            || (stripos($text, 'IBAN:') !== false && stripos($text, 'Date de valeurTransactions') !== false)) {
            return self::FORMAT_QONTO_PDF;
        }

        if (stripos($text, 'BANQUE POPULAIRE') !== false
            || stripos($text, 'DETAIL DES OPERATIONS DE VOTRE COMPTE') !== false) {
            return self::FORMAT_BPN_PDF;
        }

        if (stripos($text, 'Société Générale') !== false
            || stripos($text, 'SOCIETE GENERALE') !== false
            || stripos($text, 'RELEVÉ DES OPÉRATIONS') !== false
            || stripos($text, 'RELEVE DES OPERATIONS') !== false) {
            return self::FORMAT_SG_PDF;
        }

        if (stripos($text, 'Wise Europe') !== false
            || stripos($text, 'Wise to nazwa handlowa') !== false
            || (stripos($text, 'Wise') !== false && (
                stripos($text, 'Wyciąg z rachunku') !== false
                || stripos($text, 'Account statement') !== false
                || stripos($text, 'TRWIBEB') !== false
            ))) {
            return self::FORMAT_WISE_PDF;
        }

        if (stripos($text, 'BNP Paribas') !== false
            || stripos($text, 'PPABPLPK') !== false
            || (preg_match('/Wyci[aą]g bankowy nr/iu', $text)
                && (stripos($text, 'NRB') !== false || stripos($text, 'Saldo księgowe') !== false))) {
            return self::FORMAT_BNP_PDF;
        }

        if (stripos($text, 'Revolut') !== false
            || stripos($text, 'REVOLT21') !== false
            || (stripos($text, 'Wyciąg z konta') !== false
                && stripos($text, 'Data (UTC)') !== false
                && (stripos($text, 'Rodzaje transakcji') !== false || stripos($text, 'Opłata Revolut') !== false))) {
            return self::FORMAT_REVOLUT_PDF;
        }

        throw new InvalidArgumentException(
            'Nieobsługiwany PDF wyciągu. Obsługiwane: Credit Agricole, mBank, Qonto, Banque Populaire, Société Générale, Wise, BNP Paribas, Revolut.'
        );
    }

    private function looksLikeMt940(string $sample): bool
    {
        return (bool) preg_match('/(?<!\d):25:\s*\S+/', $sample)
            || (bool) preg_match('/\{4:[\s\S]{0,400}(?<!\d):25:/', $sample);
    }

    private function looksLikeBanquePopulaireNordCsv(string $sample): bool
    {
        $hasDate = stripos($sample, 'Date comptable') !== false;
        $hasLibelle = stripos($sample, 'Libelle') !== false || stripos($sample, 'Libell') !== false;
        $hasMoney = stripos($sample, 'Debit') !== false || stripos($sample, 'Credit') !== false;

        return $hasDate && $hasLibelle && $hasMoney;
    }

    private function looksLikeQontoCsv(string $sample): bool
    {
        $hasIban = stripos($sample, 'IBAN du compte') !== false
            || stripos($sample, 'Account IBAN') !== false;
        $hasTx = stripos($sample, 'Identifiant de transaction') !== false
            || stripos($sample, 'Transaction ID') !== false;
        $hasQonto = stripos($sample, 'Qonto') !== false;

        return $hasIban && ($hasTx || $hasQonto);
    }

    private function looksLikeSocieteGeneraleCsv(string $sample): bool
    {
        $hasNature = stripos($sample, "Nature de l'opération") !== false
            || stripos($sample, 'Nature de loperation') !== false;
        $hasLibelle = stripos($sample, 'Libell') !== false && stripos($sample, 'interbancaire') !== false;
        $hasSolde = stripos($sample, 'Solde au') !== false || stripos($sample, 'Solde;') !== false;

        return $hasNature && ($hasLibelle || $hasSolde);
    }

    private function sample(string $content): string
    {
        $chunk = substr($content, 0, 8000);
        if ($chunk === '') {
            return '';
        }

        if (! mb_check_encoding($chunk, 'UTF-8')) {
            foreach (['CP1252', 'ISO-8859-1', 'CP1250'] as $from) {
                $converted = @iconv($from, 'UTF-8//IGNORE', $chunk);
                if (is_string($converted) && $converted !== '' && mb_check_encoding($converted, 'UTF-8')) {
                    $chunk = $converted;
                    break;
                }
            }
        }

        return str_replace(["\r\n", "\r"], "\n", $chunk);
    }
}
