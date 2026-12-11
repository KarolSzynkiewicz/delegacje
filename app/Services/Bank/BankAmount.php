<?php

namespace App\Services\Bank;

use InvalidArgumentException;

/** Wspólne parsowanie kwot PL/FR z wyciągów. */
final class BankAmount
{
    public static function signed(string $raw): float
    {
        $raw = trim(str_replace(["\u{00A0}", ' ', "\t", '€', 'EUR', 'PLN'], '', $raw));
        if ($raw === '') {
            return 0.0;
        }

        $negative = str_starts_with($raw, '-') || str_starts_with($raw, '−');
        $positive = str_starts_with($raw, '+');
        $raw = ltrim($raw, '+-−');

        // FR: 1.498,97 / PL: 1 498,97 (spacje już usunięte) albo 1498,97
        if (str_contains($raw, ',') && str_contains($raw, '.')) {
            $raw = str_replace('.', '', $raw);
            $raw = str_replace(',', '.', $raw);
        } else {
            $raw = str_replace(',', '.', $raw);
        }

        if (! is_numeric($raw)) {
            throw new InvalidArgumentException("Niepoprawna kwota: {$raw}");
        }

        $value = (float) $raw;
        if ($negative) {
            return -$value;
        }
        if ($positive) {
            return $value;
        }

        return $value;
    }

    public static function absolute(string $raw): string
    {
        return number_format(abs(self::signed($raw)), 2, '.', '');
    }
}
