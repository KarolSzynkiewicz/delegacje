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

class BankMt940ImportTest extends TestCase
{
    use RefreshDatabase;

    private const SAMPLE = <<<'MT'
{4:
:20:REF001
:25:PL61109010140000071219812874
:28C:1/1
:60F:C261101PLN500,00
:61:2611021102DR100,00NTRFABC//XYZ
:86:Zapłata FV/1/2026
:62F:C261102PLN400,00
-}
MT;

    public function test_import_creates_account_transactions_and_skips_duplicate_file(): void
    {
        Storage::fake('local');
        $company = Company::create(['name' => 'Bankowa', 'nip' => '5265877635']);
        $importer = app(Mt940Importer::class);

        $first = $importer->importString(self::SAMPLE, $company, null, 'wyciag.sta');
        $this->assertCount(1, $first);
        $import = $first[0];
        $this->assertSame(BankStatementImport::STATUS_IMPORTED, $import->status);
        $this->assertSame(1, $import->transaction_count);
        $this->assertSame(1, $import->created_count);
        $this->assertSame(0, $import->duplicate_count);

        $account = BankAccount::query()->sole();
        $this->assertSame($company->id, $account->company_id);
        $this->assertSame('PL61109010140000071219812874', $account->iban);
        $this->assertSame('santander', $account->bank_code);

        $tx = BankTransaction::query()->sole();
        $this->assertSame('D', $tx->debit_credit);
        $this->assertSame('100.00', $tx->amount);
        $this->assertSame(-100.0, $tx->signedAmount());
        $this->assertSame('2026-11-02', $tx->value_date->format('Y-m-d'));
        $this->assertSame('ABC', $tx->customer_reference);
        Storage::disk('local')->assertExists($import->storage_path);

        $second = $importer->importString(self::SAMPLE, $company, null, 'wyciag-kopia.sta');
        $this->assertSame($import->id, $second[0]->id);
        $this->assertTrue((bool) $second[0]->getAttribute('skipped_duplicate_file'));
        $this->assertSame(1, BankStatementImport::count());
        $this->assertSame(1, BankTransaction::count());
    }

    public function test_reimport_of_same_operations_counts_fingerprint_duplicates(): void
    {
        Storage::fake('local');
        $company = Company::create(['name' => 'Bankowa', 'nip' => '5265877635']);
        $importer = app(Mt940Importer::class);

        $importer->importString(self::SAMPLE, $company, null, 'a.sta');

        // Ten sam ruch, inny hash pliku (zmienione :20:) — fingerprint transakcji się zgadza.
        $altered = str_replace(':20:REF001', ':20:REF002', self::SAMPLE);
        $again = $importer->importString($altered, $company, null, 'b.sta');

        $this->assertSame(1, $again[0]->transaction_count);
        $this->assertSame(0, $again[0]->created_count);
        $this->assertSame(1, $again[0]->duplicate_count);
        $this->assertSame(1, BankTransaction::count());
        $this->assertSame(2, BankStatementImport::count());
    }
}
