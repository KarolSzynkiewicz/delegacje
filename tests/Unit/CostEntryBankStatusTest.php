<?php

namespace Tests\Unit;

use App\Models\BankTransaction;
use App\Models\CostEntry;
use App\Models\CostLink;
use Illuminate\Support\ViewErrorBag;
use Tests\TestCase;

class CostEntryBankStatusTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        view()->share('errors', new ViewErrorBag);
        view()->share('canLink', true);
        view()->share('statementFilter', '');
    }

    public function test_bank_column_says_unpaid_without_links(): void
    {
        $entry = (new CostEntry)->forceFill(['id' => 7, 'name' => 'Abonament']);
        $this->view('livewire.partials.cost-entry-bank-links', [
            'entry' => $entry,
            'bankLinks' => collect(),
        ])->assertSee('Nieopłacono')
            ->assertSee('+ Z wyciągu')
            ->assertDontSee('Opłacono');
    }

    public function test_bank_column_says_paid_with_linked_transaction(): void
    {
        $entry = (new CostEntry)->forceFill(['id' => 8, 'name' => 'Abonament']);
        $tx = (new BankTransaction)->forceFill([
            'id' => 44,
            'information' => 'Przelew roczny',
            'value_date' => '2026-11-01',
            'amount' => '1200.00',
            'currency' => 'PLN',
            'debit_credit' => BankTransaction::DEBIT,
        ]);
        $link = (new CostLink)->forceFill(['id' => 9, 'bank_transaction_id' => 44]);
        $link->setRelation('bankTransaction', $tx);

        $this->view('livewire.partials.cost-entry-bank-links', [
            'entry' => $entry,
            'bankLinks' => collect([$link]),
        ])->assertSee('Opłacono')
            ->assertSee('Przelew roczny')
            ->assertDontSee('+ Z wyciągu');
    }
}
