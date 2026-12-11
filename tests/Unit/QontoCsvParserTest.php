<?php

namespace Tests\Unit;

use App\Services\Bank\BankStatementDetector;
use App\Services\Bank\QontoCsvParser;
use Tests\TestCase;

class QontoCsvParserTest extends TestCase
{
    public function test_detects_qonto_csv(): void
    {
        $detector = new BankStatementDetector;
        $content = file_get_contents(base_path('tests/Fixtures/bank/qonto.csv'));
        $this->assertSame(BankStatementDetector::FORMAT_QONTO_CSV, $detector->detect($content));
    }

    public function test_parses_qonto_export_with_iban_and_balances(): void
    {
        $content = file_get_contents(base_path('tests/Fixtures/bank/qonto.csv'));
        $statements = (new QontoCsvParser)->parse($content);

        $this->assertCount(1, $statements);
        $statement = $statements[0];
        $this->assertSame('FR7610000000000000000000001', $statement['account_identification']);
        $this->assertSame('EUR', $statement['currency']);
        $this->assertSame('4415.56', $statement['closing_balance']);
        $this->assertSame('2026-10-31', $statement['closing_balance_date']);
        $this->assertSame('2344.17', $statement['opening_balance']);
        $this->assertCount(4, $statement['transactions']);

        $first = $statement['transactions'][0];
        $this->assertSame('2026-10-31', $first['value_date']);
        $this->assertSame('D', $first['debit_credit']);
        $this->assertSame('859.00', $first['amount']);
        $this->assertSame('DUMMY HOTEL', $first['counterparty_name']);
        $this->assertSame('Carte', $first['transaction_type']);
        $this->assertNotEmpty($first['fingerprint']);
        $this->assertStringContainsString('transaction-', (string) $first['bank_reference']);

        $credit = collect($statement['transactions'])->first(
            fn (array $tx) => $tx['debit_credit'] === 'C' && $tx['amount'] === '2432.00'
        );
        $this->assertNotNull($credit);
        $this->assertSame('DUMMY CLIENT', $credit['counterparty_name']);
        $this->assertSame('RGT FACT 1', $credit['customer_reference']);
    }
}
