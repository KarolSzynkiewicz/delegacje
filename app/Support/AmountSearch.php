<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;

/**
 * Dopasowanie kwoty wpisanej w szukajkę: 400, 400,50, 1 234,50, 1.234,50, 400 PLN.
 * Cały tekst musi być kwotą — IBAN i nazwy zostają wyszukiwaniem tekstowym.
 */
class AmountSearch
{
    public static function matches(string $term): bool
    {
        return self::normalize($term) !== null;
    }

    public static function normalize(string $raw): ?string
    {
        $raw = trim($raw);
        $raw = preg_replace('/\b(pln|eur|usd|gbp|czk|nok|sek|dkk|chf)\b/iu', '', $raw) ?? $raw;
        $raw = str_replace(["\u{00A0}", "\u{202F}", ' ', "'"], '', trim($raw));
        $raw = ltrim($raw, '+');
        if (str_starts_with($raw, '-')) {
            $raw = substr($raw, 1);
        }

        if ($raw === '') {
            return null;
        }

        if (str_contains($raw, ',') && str_contains($raw, '.')) {
            $lastComma = strrpos($raw, ',');
            $lastDot = strrpos($raw, '.');
            if ($lastComma > $lastDot) {
                $raw = str_replace('.', '', $raw);
                $raw = str_replace(',', '.', $raw);
            } else {
                $raw = str_replace(',', '', $raw);
            }
        } elseif (str_contains($raw, ',')) {
            $raw = str_replace(',', '.', $raw);
        } elseif (preg_match('/^\d{1,3}(\.\d{3})+$/', $raw)) {
            $raw = str_replace('.', '', $raw);
        }

        if (! preg_match('/^(\d{1,13})(?:\.(\d{1,2}))?$/', $raw, $matches)) {
            return null;
        }

        $fraction = str_pad($matches[2] ?? '', 2, '0');

        return $matches[1].'.'.$fraction;
    }

    /**
     * OR w grupie z innymi warunkami tekstowymi (nie używać jako jedynego warunku w whereHas).
     */
    public static function apply(Builder $query, string $column, string $term): void
    {
        $needle = self::needle($column, $term);
        if ($needle === null) {
            return;
        }

        $query->orWhere($column, '=', $needle);
    }

    /**
     * AND — bezpieczne wewnątrz whereHas, obok klucza relacji.
     */
    public static function whereAmount(Builder $query, string $column, string $term): void
    {
        $needle = self::needle($column, $term);
        if ($needle === null) {
            return;
        }

        $query->where($column, '=', $needle);
    }

    private static function needle(string $column, string $term): ?string
    {
        $needle = self::normalize($term);
        if ($needle === null) {
            return null;
        }

        if (! preg_match('/^[A-Za-z0-9_.]+$/', $column)) {
            throw new \InvalidArgumentException('Nieobsługiwana kolumna kwoty.');
        }

        return $needle;
    }
}
