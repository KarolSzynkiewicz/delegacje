<?php

namespace Tests\Unit;

use App\Models\BankTransaction;
use App\Support\Mt940TypeCodes;
use Tests\TestCase;

class Mt940TypeCodesTest extends TestCase
{
    public function test_explains_standard_n_and_f_codes(): void
    {
        $fmsc = Mt940TypeCodes::resolve('FMSC');
        $this->assertNotNull($fmsc);
        $this->assertSame('FMSC', $fmsc['code']);
        $this->assertSame('Różne', $fmsc['short']);
        $this->assertSame('misc', $fmsc['key']);
        $this->assertTrue($fmsc['known']);
        $this->assertStringContainsString('zainicjowana przez bank', $fmsc['title']);

        $nchg = Mt940TypeCodes::resolve('NCHG');
        $this->assertSame('Opłata', $nchg['short']);
        $this->assertSame('fee', $nchg['key']);
        $this->assertStringContainsString('poza SWIFT', $nchg['title']);
    }

    public function test_unknown_bank_body_stays_readable(): void
    {
        $np40 = Mt940TypeCodes::resolve('NP40');
        $this->assertNotNull($np40);
        $this->assertFalse($np40['known']);
        $this->assertSame('NP40', $np40['short']);
        $this->assertStringContainsString('Kod bankowy P40', $np40['title']);
    }

    public function test_bank_transaction_list_uses_dictionary(): void
    {
        $misc = new BankTransaction(['transaction_type' => 'FMSC']);
        $this->assertSame('Różne', $misc->listTypeLabel());
        $this->assertSame('misc', $misc->listTypeKey());
        $this->assertStringContainsString('FMSC', $misc->listTypeTitle());

        $fee = new BankTransaction(['transaction_type' => 'FCHG']);
        $this->assertSame('Opłata', $fee->listTypeLabel());
        $this->assertStringContainsString('Opłaty', $fee->listTypeTitle());

        $nmsc = new BankTransaction(['transaction_type' => 'NMSC']);
        $this->assertSame('Różne', $nmsc->listTypeLabel());
        $this->assertStringContainsString('poza SWIFT', $nmsc->listTypeTitle());
    }
}
