<?php

namespace Tests\Unit;

use App\Support\PaymentHaystackNormalizer;
use App\Support\PaymentReference;
use Tests\TestCase;

class PaymentHaystackNormalizerTest extends TestCase
{
    public function test_glues_split_payment_codes_before_extraction(): void
    {
        $haystack = PaymentHaystackNormalizer::normalize("przelew zz - 99\nza naprawę");

        $this->assertStringContainsString('ZZ99', $haystack);
        $this->assertSame([99], PaymentReference::extractCostIds($haystack));
    }

    public function test_glues_zx_and_keeps_it_distinct_from_zz(): void
    {
        $haystack = PaymentHaystackNormalizer::normalize('Z X 7 oraz ZZ 15');

        $this->assertSame([7], PaymentReference::extractBatchIds($haystack));
        $this->assertSame([15], PaymentReference::extractCostIds($haystack));
    }

    public function test_collapses_spaced_ksef_number(): void
    {
        $haystack = PaymentHaystackNormalizer::normalize(
            'FV 5265877635 - 20261105 - AAAAAAAAAAAA - AF czynsz'
        );

        $this->assertSame(
            ['5265877635-20261105-AAAAAAAAAAAA-AF'],
            PaymentHaystackNormalizer::extractKsefNumbers($haystack)
        );
    }

    public function test_extracts_invoice_token_and_ignores_codes_inside_words(): void
    {
        $haystack = PaymentHaystackNormalizer::normalize('zapłata FV/11/2026 ref FR75ZZZ108561');

        $this->assertSame(['FV/11/2026'], PaymentHaystackNormalizer::extractInvoiceTokens($haystack));
        $this->assertSame([], PaymentReference::extractCostIds($haystack));
        $this->assertSame([], PaymentReference::extractBatchIds($haystack));
    }
}
