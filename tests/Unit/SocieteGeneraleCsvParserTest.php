<?php

namespace Tests\Unit;

use App\Services\Bank\BankStatementDetector;
use App\Services\Bank\SocieteGeneraleCsvParser;
use Tests\TestCase;

class SocieteGeneraleCsvParserTest extends TestCase
{
    public function test_detects_sg_csv(): void
    {
        $content = file_get_contents(base_path('tests/Fixtures/bank/societe_generale.csv'));
        $this->assertSame(
            BankStatementDetector::FORMAT_SG_CSV,
            (new BankStatementDetector)->detect($content)
        );
    }

    public function test_parses_sg_csv_with_continuations_and_iban(): void
    {
        $content = file_get_contents(base_path('tests/Fixtures/bank/societe_generale.csv'));
        $statements = (new SocieteGeneraleCsvParser)->parse($content);

        $this->assertCount(1, $statements);
        $statement = $statements[0];
        $this->assertSame('FR7630003000000000000000001', $statement['account_identification']);
        $this->assertSame('EUR', $statement['currency']);
        $this->assertSame('1442.65', $statement['closing_balance']);
        $this->assertSame('2026-11-27', $statement['closing_balance_date']);
        $this->assertCount(5, $statement['transactions']);

        $first = $statement['transactions'][0];
        $this->assertSame('2026-10-01', $first['value_date']);
        $this->assertSame('D', $first['debit_credit']);
        $this->assertSame('2.10', $first['amount']);
        $this->assertStringContainsString('DUMMY SHOP', (string) $first['information']);

        $transfer = collect($statement['transactions'])->first(
            fn (array $tx) => $tx['amount'] === '48.00' && $tx['debit_credit'] === 'D'
        );
        $this->assertNotNull($transfer);
        $this->assertSame('DUMMY COUNTERPARTY OU', $transfer['counterparty_name']);
        $this->assertSame('680391123074', $transfer['customer_reference']);
        $this->assertStringContainsString('VIR INSTANTANE', (string) $transfer['information']);

        $ikea = collect($statement['transactions'])->first(
            fn (array $tx) => str_contains((string) $tx['information'], 'DUMMY IKEA')
        );
        $this->assertNotNull($ikea);
        $this->assertSame('1498.97', $ikea['amount']);
    }
}
