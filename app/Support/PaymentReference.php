<?php

namespace App\Support;

/**
 * Kod płatności kosztu w tytule przelewu: ZZ{id} (A–Z0–9, bez znaków specjalnych).
 * Po imporcie wyciągu regex wyciąga id i spina CostEntry ↔ BankTransaction.
 */
final class PaymentReference
{
    public const PREFIX = 'ZZ';

    public static function codeFor(int $costEntryId): string
    {
        return self::PREFIX.$costEntryId;
    }

    /**
     * @return list<int>
     */
    public static function extractCostIds(string $haystack): array
    {
        if ($haystack === '') {
            return [];
        }

        if (preg_match_all('/\b'.preg_quote(self::PREFIX, '/').'\s*(\d{1,10})\b/iu', $haystack, $matches) < 1) {
            return [];
        }

        $ids = [];
        foreach ($matches[1] as $raw) {
            $id = (int) $raw;
            if ($id > 0) {
                $ids[$id] = $id;
            }
        }

        return array_values($ids);
    }
}
