<?php

namespace App\Livewire;

use App\Models\BankTransaction;
use App\Services\CostMatchingService;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Modal szczegółów operacji — osobny komponent, żeby otwarcie nie przerysowywało listy.
 */
class BankTransactionDetail extends Component
{
    public ?int $detailId = null;

    #[On('bank-open-detail')]
    public function open(int $id): void
    {
        $this->detailId = $id;
    }

    public function closeDetail(): void
    {
        $this->detailId = null;
    }

    #[On('bank-classification-saved')]
    public function refreshAfterClassification(): void
    {
        // Modal zostaje otwarty; klasyfikacja odświeża się sama.
    }

    public function render()
    {
        $detailTransaction = null;
        if ($this->detailId) {
            $detailTransaction = BankTransaction::query()
                ->with([
                    'company:id,name,nip',
                    'bankAccount:id,name,iban,account_identification,currency',
                    'import:id,original_filename,statement_number,imported_at,created_count,duplicate_count',
                    'concernable',
                    'concerns.concernable',
                    'costLinks' => fn ($q) => $q->with([
                        'ksefInvoice:id,invoice_number,seller_name,gross_amount,currency',
                        'costEntry:id,name,source_type,source_id',
                    ])->latest('id'),
                ])
                ->find($this->detailId);
            if ($detailTransaction === null) {
                $this->detailId = null;
            }
        }

        return view('livewire.bank-transaction-detail', [
            'detailTransaction' => $detailTransaction,
            'detailMatching' => $detailTransaction ? app(CostMatchingService::class) : null,
        ]);
    }
}
