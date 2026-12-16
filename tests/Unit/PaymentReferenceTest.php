<?php

namespace Tests\Unit;

use App\Support\PaymentReference;
use Tests\TestCase;

class PaymentReferenceTest extends TestCase
{
    public function test_builds_zz_code_from_cost_id(): void
    {
        $this->assertSame('ZZ4321', PaymentReference::codeFor(4321));
        $this->assertSame('ZZ1', PaymentReference::codeFor(1));
    }

    public function test_extracts_cost_ids_from_transfer_titles(): void
    {
        $this->assertSame([4321], PaymentReference::extractCostIds('ZZ4321 Wynagrodzenie lis'));
        $this->assertSame([99], PaymentReference::extractCostIds('przelew zz 99 za naprawę'));
        $this->assertSame([12, 34], PaymentReference::extractCostIds('ZZ12 i potem ZZ34'));
        $this->assertSame([], PaymentReference::extractCostIds('bez kodu jazz4321 chronicznie'));
        $this->assertSame([], PaymentReference::extractCostIds(''));
    }

    public function test_builds_zx_code_from_batch_id(): void
    {
        $this->assertSame('ZX7', PaymentReference::codeForBatch(7));
        $this->assertSame('ZX100', PaymentReference::codeForBatch(100));
    }

    public function test_extracts_batch_ids_without_confusing_them_with_zz(): void
    {
        $this->assertSame([7], PaymentReference::extractBatchIds('ZX7 lista kosztów'));
        $this->assertSame([12], PaymentReference::extractBatchIds('przelew zx 12 za trzy faktury'));
        $this->assertSame([7], PaymentReference::extractBatchIds('ZX7 oraz ZZ99'));
        $this->assertSame([99], PaymentReference::extractCostIds('ZX7 oraz ZZ99'));
        $this->assertSame([], PaymentReference::extractBatchIds('ZZ12 jazz'));
        $this->assertSame([], PaymentReference::extractBatchIds(''));
    }
}
