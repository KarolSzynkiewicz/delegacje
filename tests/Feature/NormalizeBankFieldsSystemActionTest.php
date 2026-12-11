<?php

namespace Tests\Feature;

use App\Models\BankAccount;
use App\Models\BankStatementImport;
use App\Models\BankTransaction;
use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class NormalizeBankFieldsSystemActionTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('db:seed', ['--class' => 'UserRoleSeeder']);
        $this->user = User::factory()->create(['name' => 'Admin']);
        $adminRole = Role::where('name', 'administrator')->first();
        if ($adminRole) {
            $this->user->assignRole($adminRole);
        }
    }

    public function test_system_actions_page_links_to_preview(): void
    {
        $this->actingAs($this->user)
            ->get(route('system-actions.index'))
            ->assertOk()
            ->assertSee('Normalizacja pól wyciągów bankowych')
            ->assertSee('Podgląd zmian')
            ->assertSee(route('system-actions.normalize-bank-transaction-fields.preview'), false);
    }

    public function test_preview_shows_before_after_and_apply_persists(): void
    {
        $info = 'CARTE X6523 01/10 IKEA DUMMY 1.498,97';
        $tx = $this->makeTx([
            'title' => $info,
            'information' => $info,
            'transaction_type' => 'CARTE X6523 01/10 IKEA DUMMY 1.498,97',
            'counterparty_name' => null,
            'value_date' => '2026-10-02',
        ]);

        $preview = $this->actingAs($this->user)
            ->post(route('system-actions.normalize-bank-transaction-fields.preview'), [
                'date_from' => '2026-10-01',
                'date_to' => '2026-10-31',
            ]);

        $preview->assertOk()
            ->assertSee('Zatwierdź zaznaczone')
            ->assertSee('Zatwierdź tę')
            ->assertSee('Skróć typ CARTE')
            ->assertSee('Merchant z CARTE')
            ->assertSee('Opis z wyciągu')
            ->assertSee('IKEA DUMMY')
            ->assertSee('#'.$tx->id, false)
            ->assertSee(route('bank-transactions.show', $tx->id), false);

        $this->actingAs($this->user)
            ->post(route('system-actions.normalize-bank-transaction-fields.apply'), [
                'date_from' => '2026-10-01',
                'date_to' => '2026-10-31',
                'transaction_ids' => [$tx->id],
            ])
            ->assertRedirect(route('system-actions.index'));

        $tx->refresh();
        $this->assertSame('CARTE', $tx->transaction_type);
        $this->assertSame('IKEA DUMMY', $tx->counterparty_name);
        $this->assertSame('CARTE X6523 01/10 IKEA DUMMY', $tx->information);
    }

    public function test_apply_only_selected_transaction_ids(): void
    {
        $dirty = 'CARTE X1111 01/10 SHOP A 10,00';
        $txKeep = $this->makeTx([
            'information' => $dirty,
            'transaction_type' => $dirty,
            'counterparty_name' => null,
            'value_date' => '2026-10-02',
            'fingerprint' => hash('sha256', 'keep'),
        ]);
        $txApply = $this->makeTx([
            'information' => 'CARTE X2222 02/10 SHOP B 20,00',
            'transaction_type' => 'CARTE X2222 02/10 SHOP B 20,00',
            'counterparty_name' => null,
            'value_date' => '2026-10-03',
            'fingerprint' => hash('sha256', 'apply'),
        ]);

        $this->actingAs($this->user)
            ->post(route('system-actions.normalize-bank-transaction-fields.apply'), [
                'date_from' => '2026-10-01',
                'date_to' => '2026-10-31',
                'transaction_ids' => [$txApply->id],
            ])
            ->assertRedirect(route('system-actions.index'));

        $txApply->refresh();
        $txKeep->refresh();
        $this->assertSame('CARTE', $txApply->transaction_type);
        $this->assertSame('SHOP B', $txApply->counterparty_name);
        $this->assertSame($dirty, $txKeep->transaction_type);
        $this->assertNull($txKeep->counterparty_name);
    }

    public function test_preview_with_no_changes_hides_apply(): void
    {
        $this->makeTx([
            'title' => 'Ręczny skrót',
            'information' => 'Inny opis z wyciągu',
            'transaction_type' => 'CARTE',
            'counterparty_name' => 'IKEA DUMMY',
            'value_date' => '2026-10-02',
        ]);

        $this->actingAs($this->user)
            ->post(route('system-actions.normalize-bank-transaction-fields.preview'), [
                'date_from' => '2026-10-01',
                'date_to' => '2026-10-31',
            ])
            ->assertOk()
            ->assertSee('Brak zmian')
            ->assertDontSee('Zatwierdź zaznaczone');
    }

    /**
     * @param  array<string, mixed>  $attrs
     */
    private function makeTx(array $attrs): BankTransaction
    {
        $company = Company::query()->firstOrCreate(
            ['nip' => '5265877635'],
            ['name' => 'Bankowa Norm']
        );
        $account = BankAccount::query()->firstOrCreate(
            [
                'company_id' => $company->id,
                'account_identification' => 'FR7630003007950002200299649',
            ],
            [
                'name' => 'SG',
                'iban' => 'FR7630003007950002200299649',
                'currency' => 'EUR',
            ]
        );
        $import = BankStatementImport::create([
            'company_id' => $company->id,
            'bank_account_id' => $account->id,
            'format' => 'pdf',
            'content_sha256' => hash('sha256', uniqid('import', true)),
            'transaction_count' => 1,
            'created_count' => 1,
            'status' => 'imported',
            'imported_at' => now(),
            'currency' => 'EUR',
        ]);

        $date = (string) ($attrs['value_date'] ?? '2026-10-02');

        return BankTransaction::create(array_merge([
            'company_id' => $company->id,
            'bank_account_id' => $account->id,
            'bank_statement_import_id' => $import->id,
            'value_date' => $date,
            'entry_date' => $date,
            'debit_credit' => 'D',
            'amount' => 1498.97,
            'currency' => 'EUR',
            'fingerprint' => hash('sha256', uniqid('tx', true)),
            'period_year' => 2026,
            'period_month' => 10,
        ], $attrs));
    }
}
