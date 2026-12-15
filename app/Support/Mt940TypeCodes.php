<?php

namespace App\Support;

/**
 * Słownik kodów typu z MT940 :61: (Transaction Type Identification Code).
 *
 * Format 1!a3!c: litera N/F/S + 3 znaki znaczenia (MSC, CHG, TRF…) albo S+numer SWIFT (S103).
 *
 * @see https://www.swift.com — User Handbook, field 61 subfield 6
 */
final class Mt940TypeCodes
{
    /**
     * Trzon kodu (bez N/F/S) → krótka etykieta i opis PL.
     *
     * @var array<string, array{short: string, label: string, key: string}>
     */
    private const BODIES = [
        'MSC' => ['short' => 'Różne', 'label' => 'Operacja różna / niesklasyfikowana', 'key' => 'misc'],
        'CHG' => ['short' => 'Opłata', 'label' => 'Opłaty i inne koszty bankowe', 'key' => 'fee'],
        'COM' => ['short' => 'Prowizja', 'label' => 'Prowizja bankowa', 'key' => 'fee'],
        'TRF' => ['short' => 'Przelew', 'label' => 'Przelew / transfer', 'key' => 'transfer'],
        'FEX' => ['short' => 'FX', 'label' => 'Transakcja walutowa (FX)', 'key' => 'fx'],
        'INT' => ['short' => 'Odsetki', 'label' => 'Odsetki', 'key' => 'misc'],
        'DDT' => ['short' => 'PZ', 'label' => 'Polecenie zapłaty (direct debit)', 'key' => 'misc'],
        'STO' => ['short' => 'Zlecenie', 'label' => 'Zlecenie stałe', 'key' => 'misc'],
        'CHK' => ['short' => 'Czek', 'label' => 'Czek', 'key' => 'misc'],
        'COL' => ['short' => 'Inkaso', 'label' => 'Inkaso / windykacja należności', 'key' => 'misc'],
        'DIV' => ['short' => 'Dywidenda', 'label' => 'Dywidenda', 'key' => 'misc'],
        'RTI' => ['short' => 'Zwrot', 'label' => 'Pozycja zwrócona', 'key' => 'misc'],
        'CMS' => ['short' => 'Sweep', 'label' => 'Cash management — sweeping', 'key' => 'misc'],
        'CMZ' => ['short' => 'Zero bal.', 'label' => 'Cash management — zero balancing', 'key' => 'misc'],
        'CMT' => ['short' => 'Topping', 'label' => 'Cash management — topping', 'key' => 'misc'],
        'BOE' => ['short' => 'Weksel', 'label' => 'Weksel', 'key' => 'misc'],
        'EQA' => ['short' => 'Równow.', 'label' => 'Kwota równoważna', 'key' => 'misc'],
        'LDP' => ['short' => 'Depozyt', 'label' => 'Lokata / depozyt', 'key' => 'misc'],
        'SEC' => ['short' => 'Papiery', 'label' => 'Papiery wartościowe', 'key' => 'misc'],
        'TCK' => ['short' => 'Czek podróżny', 'label' => 'Czeki podróżne', 'key' => 'misc'],
        'CLR' => ['short' => 'Czeki', 'label' => 'Czeki / cash letters', 'key' => 'misc'],
        'ECK' => ['short' => 'Euroczek', 'label' => 'Euroczek', 'key' => 'misc'],
        'DCR' => ['short' => 'Akredytywa', 'label' => 'Akredytywa dokumentowa', 'key' => 'misc'],
    ];

    private const PREFIXES = [
        'N' => 'instrukcja poza SWIFT (N…)',
        'F' => 'pozycja zainicjowana przez bank, pierwsza informacja na wyciągu (F…)',
        'S' => 'związane z komunikatem SWIFT (S…)',
    ];

    /**
     * @return array{
     *     code: string,
     *     prefix: string,
     *     body: string,
     *     short: string,
     *     label: string,
     *     key: string,
     *     title: string,
     *     known: bool
     * }|null
     */
    public static function resolve(string $raw): ?array
    {
        $parsed = self::parse($raw);
        if ($parsed === null) {
            return null;
        }

        ['prefix' => $prefix, 'body' => $body, 'code' => $code] = $parsed;
        $known = array_key_exists($body, self::BODIES);
        $meta = $known
            ? self::BODIES[$body]
            : [
                'short' => $code,
                'label' => 'Kod bankowy '.$body.' (poza standardową listą SWIFT)',
                'key' => 'other',
            ];

        $prefixHint = self::PREFIXES[$prefix] ?? 'kod MT940';
        $title = $meta['label']."\n".$prefixHint."\nKod MT940: ".$code;

        return [
            'code' => $code,
            'prefix' => $prefix,
            'body' => $body,
            'short' => $meta['short'],
            'label' => $meta['label'],
            'key' => $meta['key'],
            'title' => $title,
            'known' => $known,
        ];
    }

    /**
     * @return array{prefix: string, body: string, code: string}|null
     */
    public static function parse(string $raw): ?array
    {
        $blob = mb_strtoupper(trim($raw));
        if ($blob === '') {
            return null;
        }

        // S103 / S202 — numer komunikatu SWIFT.
        if (preg_match('/(?:^|[^A-Z0-9])(S)(\d{3})(?:[^A-Z0-9]|$)/u', $blob, $m) === 1) {
            return [
                'prefix' => 'S',
                'body' => $m[2],
                'code' => 'S'.$m[2],
            ];
        }

        // NMSC, FCHG, NTRF, NP40, N640…
        if (preg_match('/(?:^|[^A-Z0-9])([NF])([A-Z0-9]{3})(?:[^A-Z0-9]|$)/u', $blob, $m) === 1) {
            return [
                'prefix' => $m[1],
                'body' => $m[2],
                'code' => $m[1].$m[2],
            ];
        }

        // Czysty kod 4-znakowy bez otoczenia.
        if (preg_match('/^([NFS])([A-Z0-9]{3})$/u', $blob, $m) === 1) {
            return [
                'prefix' => $m[1],
                'body' => $m[2],
                'code' => $m[1].$m[2],
            ];
        }

        return null;
    }
}
