<?php

namespace App\Support;

/**
 * Kod płatności kosztu w tytule przelewu: ZZ{id} (A–Z0–9, bez znaków specjalnych).
 * Po imporcie wyciągu regex wyciąga id i spina CostEntry ↔ BankTransaction.
 */
final class PaymentReference
{
    public const PREFIX = 'ZZ';

    public const BATCH_PREFIX = 'ZX';

    public static function codeFor(int $costEntryId): string
    {
        return self::PREFIX.$costEntryId;
    }

    public static function codeForBatch(int $batchId): string
    {
        return self::BATCH_PREFIX.$batchId;
    }

    /**
     * @return list<int>
     */
    public static function extractCostIds(string $haystack): array
    {
        return self::extractPrefixedIds($haystack, self::PREFIX);
    }

    /**
     * @return list<int>
     */
    public static function extractBatchIds(string $haystack): array
    {
        return self::extractPrefixedIds($haystack, self::BATCH_PREFIX);
    }

    /**
     * @return list<int>
     */
    private static function extractPrefixedIds(string $haystack, string $prefix): array
    {
        if ($haystack === '') {
            return [];
        }

        if (preg_match_all('/\b'.preg_quote($prefix, '/').'\s*(\d{1,10})\b/iu', $haystack, $matches) < 1) {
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
