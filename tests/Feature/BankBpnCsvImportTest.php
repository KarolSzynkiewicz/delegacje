<?php

namespace Tests\Feature;

use App\Models\BankAccount;
use App\Models\BankStatementImport;
use App\Models\BankTransaction;
use App\Models\Company;
use App\Services\Bank\Mt940Importer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Tests\TestCase;

class BankBpnCsvImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_import_bpn_csv_creates_account_and_transactions(): void
    {
        Storage::fake('local');
        $company = Company::create(['name' => 'Dummy Co', 'nip' => '5265877635']);
        $content = file_get_contents(base_path('tests/Fixtures/bank/banque_populaire_nord.csv'));
        $importer = app(Mt940Importer::class);

        $imports = $importer->importString($content, $company, null, 'bpn-octobre.csv');
        $this->assertCount(1, $imports);
        $import = $imports[0];

        $this->assertSame(BankStatementImport::FORMAT_BPN_CSV, $import->format);
        $this->assertSame(BankStatementImport::STATUS_IMPORTED, $import->status);
        $this->assertSame($import->transaction_count, $import->created_count);
        $this->assertSame(0, $import->duplicate_count);
        $this->assertSame('1424.94', $import->closing_balance);
        $this->assertSame('EUR', $import->currency);

        $account = BankAccount::query()->sole();
        $this->assertSame('12345678901', $account->account_identification);
        $this->assertSame('EUR', $account->currency);

        $this->assertSame($import->transaction_count, BankTransaction::count());
        $debit = BankTransaction::query()->where('customer_reference', 'REF001')->sole();
        $this->assertSame('D', $debit->debit_credit);
        $this->assertSame('37.72', $debit->amount);
        $this->assertSame('2026-10-26', $debit->value_date->format('Y-m-d'));

        $again = $importer->importString($content, $company, null, 'bpn-copie.csv');
        $this->assertTrue((bool) $again[0]->getAttribute('skipped_duplicate_file'));
        $this->assertSame(1, BankStatementImport::count());
    }

    public function test_matches_existing_french_iban_account(): void
    {
        Storage::fake('local');
        $company = Company::create(['name' => 'Dummy Co', 'nip' => '5265877635']);
        $account = BankAccount::query()->create([
            'company_id' => $company->id,
            'account_identification' => 'FR7613507001501234567890156',
            'iban' => 'FR7613507001501234567890156',
            'name' => 'BPN EUR',
            'currency' => 'EUR',
            'is_active' => true,
        ]);

        $content = file_get_contents(base_path('tests/Fixtures/bank/banque_populaire_nord.csv'));
        $imports = app(Mt940Importer::class)->importString($content, $company, null, 'bpn.csv');

        $this->assertSame(1, BankAccount::count());
        $this->assertSame($account->id, $imports[0]->bank_account_id);
        $this->assertSame(3, BankTransaction::where('bank_account_id', $account->id)->count());
    }

    public function test_sans_soldes_requires_fallback_account(): void
    {
        Storage::fake('local');
        $company = Company::create(['name' => 'Dummy Co', 'nip' => '5265877635']);
        $content = file_get_contents(base_path('tests/Fixtures/bank/banque_populaire_nord_sans_soldes.csv'));
        $importer = app(Mt940Importer::class);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('nie zawiera numeru rachunku');
        $importer->importString($content, $company, null, 'sans.csv');
    }

    public function test_sans_soldes_imports_onto_intended_account(): void
    {
        Storage::fake('local');
        $company = Company::create(['name' => 'Dummy Co', 'nip' => '5265877635']);
        $account = BankAccount::query()->create([
            'company_id' => $company->id,
            'account_identification' => '12345678901',
            'name' => 'BPN',
            'currency' => 'EUR',
            'is_active' => true,
        ]);

        $content = file_get_contents(base_path('tests/Fixtures/bank/banque_populaire_nord_sans_soldes.csv'));
        $imports = app(Mt940Importer::class)->importString(
            $content,
            $company,
            null,
            'sans.csv',
            null,
            $account,
        );

        $this->assertSame($account->id, $imports[0]->bank_account_id);
        $this->assertSame(BankStatementImport::FORMAT_BPN_CSV, $imports[0]->format);
        $this->assertSame(3, BankTransaction::where('bank_account_id', $account->id)->count());
    }
}
