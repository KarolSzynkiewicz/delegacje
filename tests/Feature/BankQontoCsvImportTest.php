<?php

namespace Tests\Feature;

use App\Models\BankAccount;
use App\Models\BankStatementImport;
use App\Models\BankTransaction;
use App\Models\Company;
use App\Services\Bank\Mt940Importer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BankQontoCsvImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_import_qonto_csv_creates_account_and_transactions(): void
    {
        Storage::fake('local');
        $company = Company::create(['name' => 'Dummy Co', 'nip' => '5265877635']);
        $content = file_get_contents(base_path('tests/Fixtures/bank/qonto.csv'));
        $importer = app(Mt940Importer::class);

        $imports = $importer->importString($content, $company, null, 'qonto-octobre.csv');
        $this->assertCount(1, $imports);
        $import = $imports[0];

        $this->assertSame(BankStatementImport::FORMAT_QONTO_CSV, $import->format);
        $this->assertSame(4, $import->transaction_count);
        $this->assertSame(4, $import->created_count);
        $this->assertSame('4415.56', $import->closing_balance);
        $this->assertSame('EUR', $import->currency);

        $account = BankAccount::query()->sole();
        $this->assertSame('FR7610000000000000000000001', $account->iban);
        $this->assertSame('qonto', $account->bank_code);
        $this->assertSame(4, BankTransaction::count());

        $card = BankTransaction::query()
            ->where('counterparty_name', 'DUMMY HOTEL')
            ->where('amount', '859.00')
            ->sole();
        $this->assertSame('D', $card->debit_credit);
        $this->assertSame('Carte', $card->transaction_type);

        $again = $importer->importString($content, $company, null, 'qonto-copie.csv');
        $this->assertTrue((bool) $again[0]->getAttribute('skipped_duplicate_file'));
        $this->assertSame(1, BankStatementImport::count());
        $this->assertSame(4, BankTransaction::count());
    }

    public function test_matches_existing_qonto_iban_account(): void
    {
        Storage::fake('local');
        $company = Company::create(['name' => 'Dummy Co', 'nip' => '5265877635']);
        $account = BankAccount::query()->create([
            'company_id' => $company->id,
            'account_identification' => 'FR7610000000000000000000001',
            'iban' => 'FR7610000000000000000000001',
            'name' => 'Qonto principal',
            'bank_code' => 'qonto',
            'currency' => 'EUR',
            'is_active' => true,
        ]);

        $content = file_get_contents(base_path('tests/Fixtures/bank/qonto.csv'));
        $imports = app(Mt940Importer::class)->importString($content, $company, null, 'qonto.csv');

        $this->assertSame(1, BankAccount::count());
        $this->assertSame($account->id, $imports[0]->bank_account_id);
        $this->assertSame(4, BankTransaction::where('bank_account_id', $account->id)->count());
    }
}
