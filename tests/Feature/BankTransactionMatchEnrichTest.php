<?php

namespace Tests\Feature;

use App\Models\BankAccount;
use App\Models\BankTransaction;
use App\Models\Company;
use App\Services\Bank\BankTransactionMatcher;
use App\Services\Bank\Mt940Importer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BankTransactionMatchEnrichTest extends TestCase
{
    use RefreshDatabase;

    private const SPARSE = <<<'MT'
{4:
:20:REF001
:25:PL61109010140000071219812874
:28C:1/1
:60F:C261101PLN500,00
:61:2611021102DR100,00NTRFABC//XYZ
:86:Przelew
:62F:C261102PLN400,00
-}
MT;

    private const RICHER_PLUS_NEW = <<<'MT'
{4:
:20:REF002
:25:PL61109010140000071219812874
:28C:2/1
:60F:C261102PLN400,00
:61:2611021102DR100,00NTRFABC//XYZ
:86:~32~ACME SP Z O O~20~Zapłata FV/1/2026 za usługę doradczą
:61:2611031103CR50,00NTRFDEF//UVW
:86:~32~Klient Test~20~Wpłata zaliczki
:62F:C261103PLN350,00
-}
MT;

    public function test_preview_marks_overlap_as_enrich_and_new(): void
    {
        Storage::fake('local');
        $company = Company::create(['name' => 'Bankowa', 'nip' => '5265877635']);
        $importer = app(Mt940Importer::class);

        $importer->importString(self::SPARSE, $company, null, 'sparse.sta');
        $this->assertSame(1, BankTransaction::count());

        $rows = $importer->previewLines(self::RICHER_PLUS_NEW);
        $this->assertCount(2, $rows);

        $byAmount = collect($rows)->keyBy(fn (array $row) => (string) $row['amount']);
        $enrich = $byAmount->get('100.00');
        $fresh = $byAmount->get('50.00');

        $this->assertSame('enrich', $enrich['match_status']);
        $this->assertTrue($enrich['exists']);
        $this->assertNotEmpty($enrich['enrich_proposal']);
        $this->assertTrue($enrich['apply_enrich']);

        $this->assertSame('new', $fresh['match_status']);
        $this->assertFalse($fresh['exists']);
    }

    public function test_import_enriches_existing_and_creates_only_new(): void
    {
        Storage::fake('local');
        $company = Company::create(['name' => 'Bankowa', 'nip' => '5265877635']);
        $importer = app(Mt940Importer::class);

        $importer->importString(self::SPARSE, $company, null, 'sparse.sta');
        $existing = BankTransaction::query()->sole();
        $this->assertSame('Przelew', $existing->information);
        $sparseFp = $existing->fingerprint;

        $again = $importer->importString(self::RICHER_PLUS_NEW, $company, null, 'richer.sta');
        $this->assertSame(1, $again[0]->created_count);
        $this->assertSame(0, $again[0]->duplicate_count);
        $this->assertSame(1, (int) $again[0]->getAttribute('enriched_count'));
        $this->assertSame(2, BankTransaction::count());

        $existing->refresh();
        $this->assertSame($sparseFp, $existing->fingerprint);
        $this->assertNotSame('Przelew', $existing->information);
        $this->assertStringContainsString('Zapłata FV/1/2026', (string) $existing->information);
        $this->assertSame('ACME SP Z O O', $existing->counterparty_name);

        $created = BankTransaction::query()->where('amount', '50.00')->sole();
        $this->assertSame('C', $created->debit_credit);
        $this->assertSame('Klient Test', $created->counterparty_name);
    }

    public function test_preview_decision_can_skip_enrichment(): void
    {
        Storage::fake('local');
        $company = Company::create(['name' => 'Bankowa', 'nip' => '5265877635']);
        $importer = app(Mt940Importer::class);

        $importer->importString(self::SPARSE, $company, null, 'sparse.sta');
        $before = BankTransaction::query()->sole()->information;

        $rows = $importer->previewLines(self::RICHER_PLUS_NEW);
        foreach ($rows as &$row) {
            if (($row['match_status'] ?? '') === 'enrich') {
                $row['apply_enrich'] = false;
            }
        }
        unset($row);

        $again = $importer->importString(
            self::RICHER_PLUS_NEW,
            $company,
            null,
            'richer.sta',
            null,
            null,
            $rows,
        );

        $this->assertSame(1, $again[0]->created_count);
        $this->assertSame(1, $again[0]->duplicate_count);
        $this->assertSame(0, (int) $again[0]->getAttribute('enriched_count'));
        $this->assertSame($before, BankTransaction::query()->where('amount', '100.00')->value('information'));
        $this->assertSame(2, BankTransaction::count());
    }

    public function test_matcher_prefers_fingerprint_then_business_key(): void
    {
        Storage::fake('local');
        $company = Company::create(['name' => 'Bankowa', 'nip' => '5265877635']);
        app(Mt940Importer::class)->importString(self::SPARSE, $company, null, 'sparse.sta');

        $account = BankAccount::query()->sole();
        $existing = BankTransaction::query()->sole();
        $existing->forceFill([
            'information' => 'Przelew',
            'counterparty_name' => null,
            'fingerprint' => 'fp-existing',
        ])->save();

        $matcher = app(BankTransactionMatcher::class);
        $matched = $matcher->match($account, [[
            'value_date' => '2026-11-02',
            'debit_credit' => 'D',
            'amount' => '100.00',
            'fingerprint' => 'fp-other-format',
            'counterparty_name' => 'ACME',
            'information' => 'Szczegółowy opis operacji kartą w sklepie ACME',
        ]]);

        $this->assertSame('enrich', $matched[0]['match_status']);
        $this->assertTrue($matched[0]['existing']->is($existing));
        $this->assertArrayHasKey('counterparty_name', $matched[0]['enrich_proposal']);
        $this->assertArrayHasKey('information', $matched[0]['enrich_proposal']);
    }
}
