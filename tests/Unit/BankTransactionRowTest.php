<?php

namespace Tests\Unit;

use App\Models\BankTransaction;
use App\Models\BankTransactionSplit;
use Illuminate\Support\ViewErrorBag;
use Tests\TestCase;

class BankTransactionRowTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        view()->share('errors', new ViewErrorBag);
    }

    public function test_table_and_card_show_notes_and_editable_splits(): void
    {
        $transaction = $this->operation();
        $transaction->notes = "Zakup\n  <materiałów>";
        $transaction->splits->first()->notes = 'Część dla biura';

        foreach (['bank-transaction-row', 'bank-transaction-row-card'] as $view) {
            $html = $this->view("livewire.partials.{$view}", [
                'transaction' => $transaction,
                'canUpdate' => true,
                'categoryGroupOptions' => [],
                'concernableTypeOptions' => [],
            ])->assertSee('datetime="2026-11-09"', false)
                ->assertSee('>lis</span>', false)
                ->assertSee('>09</span>', false)
                ->assertSee('Zakup <materiałów>')
                ->assertSee('Część dla biura')
                ->assertSee('wire:model.blur="splitRows.11.amount"', false)
                ->assertSee('wire:model.blur="splitRows.12.name"', false)
                ->assertDontSee('wire:model="invoiceUploads.1"', false)
                ->assertSee('wire:model="splitInvoiceUploads.11"', false)
                ->assertSee('Kwoty zgodne');
            $html->assertSee('data-bank-open="category"', false)
                ->assertSee('all:1', false);
            if ($view === 'bank-transaction-row') {
                $html->assertSee('>2</', false)
                    ->assertDontSee('÷ 2')
                    ->assertSee('Wspólna kategoria');
            } else {
                $html->assertSee('Podpozycje (2)')
                    ->assertSee('Kategoria dla wszystkich');
            }
        }
    }

    public function test_unsplit_debit_opens_split_count_dialog_on_click(): void
    {
        $transaction = $this->operation();
        $transaction->setRelation('splits', collect());

        $this->view('livewire.partials.bank-transaction-row', [
            'transaction' => $transaction,
            'canUpdate' => true,
            'categoryGroupOptions' => [],
            'concernableTypeOptions' => [],
        ])->assertSee('Na ile podpozycji podzielić?')
            ->assertSee('Pierwszy miesiąc')
            ->assertSee('Kaskada co miesiąc')
            ->assertSee('bank-split-fork', false)
            ->assertDontSee('bank-split-parts__n')
            ->assertDontSee('÷ 2');
    }

    public function test_read_only_preview_ignores_empty_notes_and_preserves_full_text(): void
    {
        $transaction = $this->operation();
        $transaction->notes = '   ';
        $this->view('livewire.partials.bank-doc-icons', compact('transaction'))
            ->assertDontSee('bank-note-preview');

        $transaction->notes = str_repeat('a', 150);
        $this->view('livewire.partials.bank-doc-icons', compact('transaction'))
            ->assertSee('bank-note-preview')
            ->assertSee(str_repeat('a', 120).'…')
            ->assertSee($transaction->notes)
            ->assertSee('readonly');
    }

    public function test_balance_distinguishes_missing_surplus_and_empty_amounts(): void
    {
        $transaction = $this->operation();
        foreach ([[25, 'Pozostało'], [75, 'Nadwyżka'], [0, 'Uzupełnij puste kwoty']] as [$amount, $status]) {
            $transaction->splits->first()->amount = $amount;
            $transaction->splits->last()->amount = $amount === 0 ? 100 : 50;
            $foot = $this->view('livewire.partials.bank-split-foot', [
                'transaction' => $transaction,
                'canUpdate' => false,
            ])->assertSee($status)->assertDontSee('Dodaj podpozycję');
            if ($amount !== 0) {
                $foot->assertSee('25,00 PLN');
            }
        }
    }

    private function operation(): BankTransaction
    {
        $transaction = (new BankTransaction)->forceFill([
            'id' => 1, 'value_date' => '2026-11-09', 'amount' => '100.00',
            'currency' => 'PLN', 'debit_credit' => BankTransaction::DEBIT,
        ]);
        foreach (['company', 'bankAccount', 'import', 'concernable'] as $relation) {
            $transaction->setRelation($relation, null);
        }
        $transaction->setRelation('activeCostLinks', collect());
        $transaction->setRelation('splits', collect([11, 12])->map(fn ($id, $position) => (new BankTransactionSplit)
            ->forceFill(['id' => $id, 'amount' => '50.00', 'position' => $position])
            ->setRelation('activeCostLinks', collect())
            ->setRelation('concernable', null)));

        return $transaction;
    }
}
