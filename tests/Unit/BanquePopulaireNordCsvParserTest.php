<?php

namespace Tests\Unit;

use App\Services\Bank\BankStatementDetector;
use App\Services\Bank\BanquePopulaireNordCsvParser;
use Tests\TestCase;

class BanquePopulaireNordCsvParserTest extends TestCase
{
    public function test_detects_bpn_csv_and_mt940(): void
    {
        $detector = new BankStatementDetector;
        $withBalances = file_get_contents(base_path('tests/Fixtures/bank/banque_populaire_nord.csv'));
        $this->assertSame(BankStatementDetector::FORMAT_BPN_CSV, $detector->detect($withBalances));

        $mt = "{4:\n:20:X\n:25:PL61109010140000071219812874\n-}";
        $this->assertSame(BankStatementDetector::FORMAT_MT940, $detector->detect($mt));
    }

    public function test_parses_csv_with_balances_and_account_header(): void
    {
        $content = file_get_contents(base_path('tests/Fixtures/bank/banque_populaire_nord.csv'));
        $statements = (new BanquePopulaireNordCsvParser)->parse($content);

        $this->assertCount(1, $statements);
        $statement = $statements[0];
        $this->assertSame('12345678901', $statement['account_identification']);
        $this->assertSame('EUR', $statement['currency']);
        $this->assertSame('2026-10-01', $statement['opening_balance_date']);
        $this->assertSame('2026-10-31', $statement['closing_balance_date']);
        $this->assertSame('2054.82', $statement['opening_balance']);
        $this->assertSame('1424.94', $statement['closing_balance']);
        $this->assertSame('C', $statement['opening_balance_dc']);
        $this->assertSame('C', $statement['closing_balance_dc']);
        $this->assertSame('20261001-20261031', $statement['statement_number']);
        $this->assertCount(3, $statement['transactions']);

        $first = $statement['transactions'][0];
        $this->assertSame('2026-10-26', $first['value_date']);
        $this->assertSame('D', $first['debit_credit']);
        $this->assertSame('37.72', $first['amount']);
        $this->assertSame('REF001', $first['customer_reference']);
        $this->assertNotEmpty($first['fingerprint']);

        $credit = collect($statement['transactions'])->firstWhere('debit_credit', 'C');
        $this->assertNotNull($credit);
        $this->assertSame('4000.00', $credit['amount']);
    }

    public function test_parses_csv_without_account_header(): void
    {
        $content = file_get_contents(base_path('tests/Fixtures/bank/banque_populaire_nord_sans_soldes.csv'));
        $statements = (new BanquePopulaireNordCsvParser)->parse($content);

        $this->assertCount(1, $statements);
        $this->assertSame('', $statements[0]['account_identification']);
        $this->assertNull($statements[0]['opening_balance']);
        $this->assertNull($statements[0]['closing_balance']);
        $this->assertCount(3, $statements[0]['transactions']);
    }
}
