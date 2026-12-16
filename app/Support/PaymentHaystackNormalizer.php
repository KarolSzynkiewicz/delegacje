<?php

namespace App\Support;

use App\Models\BankTransaction;

/**
 * Tekst tytułu przelewu do szukania ZZ / ZX / numeru KSeF.
 * Nie zapisuje pól wyciągu — tylko składa i czyści haystack w pamięci.
 */
final class PaymentHaystackNormalizer
{
    public static function fromTransaction(BankTransaction $transaction): string
    {
        $parts = [
            $transaction->title,
            $transaction->information,
            $transaction->customer_reference,
            $transaction->bank_reference,
        ];

        $chunks = [];
        foreach ($parts as $part) {
            if (! is_string($part)) {
                continue;
            }
            $part = trim($part);
            if ($part !== '') {
                $chunks[] = $part;
            }
        }

        return self::normalize(implode("\n", $chunks));
    }

    public static function normalize(string $raw): string
    {
        $text = str_replace(["\r\n", "\r", "\n", "\t", "\u{00A0}"], ' ', $raw);
        $text = mb_strtoupper($text, 'UTF-8');
        $text = preg_replace('/\b(ZZ|ZX)[\s.\-\/]+(\d{1,10})\b/u', '$1$2', $text) ?? $text;
        $text = preg_replace('/\bZ\s+Z\s*(\d{1,10})\b/u', 'ZZ$1', $text) ?? $text;
        $text = preg_replace('/\bZ\s+X\s*(\d{1,10})\b/u', 'ZX$1', $text) ?? $text;
        $text = preg_replace(
            '/\b(\d{10})\s*-\s*(\d{8})\s*-\s*([A-Z0-9]{10,16})\s*-\s*([A-Z0-9]{2})\b/u',
            '$1-$2-$3-$4',
            $text
        ) ?? $text;
        $text = preg_replace('/\s+/u', ' ', $text) ?? $text;

        return trim($text);
    }

    /**
     * @return list<string>
     */
    public static function extractKsefNumbers(string $normalized): array
    {
        if ($normalized === '') {
            return [];
        }

        if (preg_match_all('/\b(\d{10}-\d{8}-[A-Z0-9]{10,16}-[A-Z0-9]{2})\b/u', $normalized, $matches) < 1) {
            return [];
        }

        $numbers = [];
        foreach ($matches[1] as $number) {
            $numbers[$number] = $number;
        }

        return array_values($numbers);
    }

    /**
     * Tokeny w rodzaju FV/1/2026. Krótkie gołe numery odpadają.
     *
     * @return list<string>
     */
    public static function extractInvoiceTokens(string $normalized): array
    {
        if ($normalized === '') {
            return [];
        }

        if (preg_match_all('/\b[A-Z]{1,8}(?:[\/\-.][A-Z0-9]{1,12}){1,6}\b/u', $normalized, $matches) < 1) {
            return [];
        }

        $tokens = [];
        foreach ($matches[0] as $token) {
            if (mb_strlen($token) < 5 || ! preg_match('/\d/', $token)) {
                continue;
            }
            $tokens[$token] = $token;
        }

        return array_values($tokens);
    }
}
