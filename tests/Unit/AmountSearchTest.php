<?php

namespace Tests\Unit;

use App\Support\AmountSearch;
use PHPUnit\Framework\TestCase;

class AmountSearchTest extends TestCase
{
    public function test_normalizes_polish_and_grouped_amounts(): void
    {
        $this->assertSame('400.00', AmountSearch::normalize('400'));
        $this->assertSame('400.50', AmountSearch::normalize('400,5'));
        $this->assertSame('400.50', AmountSearch::normalize('400.50'));
        $this->assertSame('1234.50', AmountSearch::normalize('1 234,50'));
        $this->assertSame('1234.50', AmountSearch::normalize("1\u{00A0}234,50"));
        $this->assertSame('1234.50', AmountSearch::normalize('1.234,50'));
        $this->assertSame('1234.50', AmountSearch::normalize('1,234.50'));
        $this->assertSame('1234.00', AmountSearch::normalize('1.234'));
        $this->assertSame('400.00', AmountSearch::normalize('400 PLN'));
    }

    public function test_leaves_text_and_long_identifiers_alone(): void
    {
        $this->assertNull(AmountSearch::normalize('Anna Kowalska'));
        $this->assertNull(AmountSearch::normalize('PL61109010140000071219812874'));
        $this->assertNull(AmountSearch::normalize(''));
        $this->assertFalse(AmountSearch::matches('Czynsz 400'));
    }
}
