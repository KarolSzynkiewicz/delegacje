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
}
