<?php

namespace Tests\Unit;

use App\Models\BankAccount;
use App\Models\BankStatementImport;
use App\Models\BankTransaction;
use App\Models\Company;
use App\Support\Export\BankTransactionCsv;
use Carbon\Carbon;
use Tests\TestCase;

class BankTransactionCsvTest extends TestCase
{
    public function test_map_includes_company_bank_import_format_and_counterparty(): void
    {
        $company = new Company(['name' => 'Export Co', 'nip' => '5265877635']);
        $account = new BankAccount([
            'name' => 'CA EUR …8016',
            'iban' => 'PL42194010763293801600000000',
            'account_identification' => 'PL42194010763293801600000000',
            'bank_code' => 'ca',
            'currency' => 'EUR',
        ]);
        $import = new BankStatementImport([
            'format' => BankStatementImport::FORMAT_CA_PDF,
            'original_filename' => 'WyciagRachunku.pdf',
            'statement_number' => '9',
            'transaction_reference' => 'CA-9-EUR',
            'imported_at' => Carbon::parse('2026-12-11 12:00:00'),
        ]);

        $tx = new BankTransaction([
            'id' => 42,
            'value_date' => '2026-11-15',
            'entry_date' => '2026-11-15',
            'debit_credit' => 'D',
            'amount' => '250.00',
            'currency' => 'EUR',
            'information' => 'Przelew wychodzący SEPA',
            'counterparty_name' => 'DUMMY SUPPLIER',
            'counterparty_iban' => 'LT443250098178262545',
            'transaction_type' => 'Przelew wychodzący SEPA',
            'fingerprint' => 'abc',
            'period_year' => 2026,
            'period_month' => 11,
            'raw_86' => 'full detail block',
            'financially_irrelevant' => false,
            'mpk_type' => \App\Models\CostEntry::MPK_COMPANY,
            'mpk_manual' => true,
        ]);
        $tx->setRelation('company', $company);
        $tx->setRelation('bankAccount', $account);
        $tx->setRelation('import', $import);

        $row = BankTransactionCsv::map($tx);
        $byHeader = array_combine(BankTransactionCsv::headers(), $row);

        $this->assertSame('Export Co', $byHeader['Spółka']);
        $this->assertSame('DUMMY SUPPLIER', $byHeader['Kontrahent']);
        $this->assertSame('LT443250098178262545', $byHeader['Kontrahent IBAN']);
        $this->assertSame('Credit Agricole PDF', $byHeader['Import — format']);
        $this->assertSame('ca_pdf', $byHeader['Import — format (kod)']);
        $this->assertSame('WyciagRachunku.pdf', $byHeader['Import — plik']);
        $this->assertSame('PL42194010763293801600000000', $byHeader['Konto — IBAN']);
        $this->assertSame('ca', $byHeader['Bank — kod']);
        $this->assertSame('Crédit Agricole', $byHeader['Bank — nazwa']);
        $this->assertSame('Obciążenie', $byHeader['Strona']);
        $this->assertSame('250,00', $byHeader['Kwota']);
        $this->assertSame('-250,00', $byHeader['Kwota ze znakiem']);
        $this->assertSame('Cała firma', $byHeader['MPK']);
        $this->assertArrayNotHasKey('Fingerprint', $byHeader);
        $this->assertArrayNotHasKey('Raw 61', $byHeader);
        $this->assertArrayNotHasKey('Raw 86', $byHeader);
    }

    public function test_ca_pdf_format_label(): void
    {
        $import = new BankStatementImport(['format' => BankStatementImport::FORMAT_CA_PDF]);
        $this->assertSame('Credit Agricole PDF', $import->formatLabel());
    }
}
