<?php

namespace App\Services\Ksef;

use App\Exceptions\KsefException;
use Illuminate\Support\Facades\Cache;

/**
 * Lokalny licznik zapytań do KSeF w przesuwającym się oknie (jak po stronie KSeF),
 * osobno dla spółki, środowiska i rodzaju endpointu.
 */
class KsefRateBudget
{
    public function consume(string $bucket, int $companyId, string $environment): void
    {
        $limits = (array) config("ksef.rate_budget.{$bucket}", []);
        $key = "ksef-budget:{$bucket}:{$environment}:{$companyId}";
        $now = microtime(true);

        Cache::lock($key.':lock', 10)->block(5, function () use ($key, $limits, $now) {
            $calls = array_values(array_filter(
                (array) Cache::get($key, []),
                fn (float $at) => $at > $now - 3600,
            ));

            $lastMinute = array_filter($calls, fn (float $at) => $at > $now - 60);

            if (isset($limits['per_minute']) && count($lastMinute) >= $limits['per_minute']) {
                throw KsefException::budgetExhausted(max(1, (int) ceil(min($lastMinute) + 60 - $now)));
            }

            if (isset($limits['per_hour']) && count($calls) >= $limits['per_hour']) {
                throw KsefException::budgetExhausted(max(1, (int) ceil(min($calls) + 3600 - $now)));
            }

            $calls[] = $now;
            Cache::put($key, $calls, 3600);
        });
    }

    public function remaining(string $bucket, int $companyId, string $environment): int
    {
        $limit = (int) config("ksef.rate_budget.{$bucket}.per_hour", PHP_INT_MAX);
        $now = microtime(true);
        $calls = array_filter(
            (array) Cache::get("ksef-budget:{$bucket}:{$environment}:{$companyId}", []),
            fn (float $at) => $at > $now - 3600,
        );

        return max(0, $limit - count($calls));
    }
}
