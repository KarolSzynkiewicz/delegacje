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

class BankSgCsvImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_import_sg_csv_creates_account_and_transactions(): void
    {
        Storage::fake('local');
        $company = Company::create(['name' => 'Dummy Co', 'nip' => '5265877635']);
        $content = file_get_contents(base_path('tests/Fixtures/bank/societe_generale.csv'));
        $importer = app(Mt940Importer::class);

        $imports = $importer->importString($content, $company, null, 'sg-octobre.csv');
        $this->assertCount(1, $imports);
        $import = $imports[0];

        $this->assertSame(BankStatementImport::FORMAT_SG_CSV, $import->format);
        $this->assertSame(5, $import->transaction_count);
        $this->assertSame(5, $import->created_count);
        $this->assertSame('1442.65', $import->closing_balance);

        $account = BankAccount::query()->sole();
        $this->assertSame('FR7630003000000000000000001', $account->iban);
        $this->assertSame('sg', $account->bank_code);
        $this->assertSame(5, BankTransaction::count());

        $again = $importer->importString($content, $company, null, 'sg-copie.csv');
        $this->assertTrue((bool) $again[0]->getAttribute('skipped_duplicate_file'));
        $this->assertSame(1, BankStatementImport::count());
    }

    public function test_find_account_matches_french_rib_to_stored_iban(): void
    {
        $company = Company::create(['name' => 'Dummy Co', 'nip' => '5265877635']);
        $iban = 'FR7630003007950002200299649';
        $account = BankAccount::create([
            'company_id' => $company->id,
            'name' => 'SG EUR',
            'account_identification' => $iban,
            'iban' => $iban,
            'bank_code' => 'sg',
            'currency' => 'EUR',
            'is_active' => true,
        ]);

        $importer = app(Mt940Importer::class);

        $this->assertTrue($account->is(
            $importer->findAccountByIdentification('30003007950002200299649')
        ));
        $this->assertTrue($account->is(
            $importer->findAccountByIdentification($iban)
        ));
        $this->assertSame(
            $iban,
            BankAccount::frenchIbanFromRib('30003 00795 00022002996 49')
        );
    }
}
