<?php

namespace App\Http\Controllers;

use App\Models\BankTransaction;
use App\Models\BankTransactionSplit;
use App\Support\StoredInvoice;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BankTransactionController extends Controller
{
    public function index(): View
    {
        return view('bank-transactions.index');
    }

    public function show(BankTransaction $bankTransaction): View
    {
        $bankTransaction->load([
            'company:id,name,nip',
            'bankAccount:id,name,iban,account_identification,currency',
            'import:id,original_filename,statement_number,imported_at,created_count,duplicate_count',
            'concernable',
            'concerns.concernable',
            'mpkProject:id,name',
            'activeCostLinks.costEntry:id,mpk_type,mpk_id',
            'costLinks' => fn ($q) => $q->with([
                'ksefInvoice:id,invoice_number,seller_name,gross_amount,currency',
                'costEntry:id,name,source_type,source_id',
            ])->latest('id'),
        ]);

        return view('bank-transactions.show', [
            'transaction' => $bankTransaction,
            'matching' => app(\App\Services\CostMatchingService::class),
        ]);
    }

    public function invoice(BankTransaction $bankTransaction): StreamedResponse
    {
        abort_unless($bankTransaction->hasInvoice(), 404);

        return StoredInvoice::download(
            (string) $bankTransaction->invoice_path,
            $bankTransaction->invoiceLabel(),
            [StoredInvoice::BANK_PREFIX, StoredInvoice::COST_PREFIX],
        );
    }

    public function splitInvoice(BankTransaction $bankTransaction, BankTransactionSplit $split): StreamedResponse
    {
        abort_unless((int) $split->bank_transaction_id === (int) $bankTransaction->id, 404);
        abort_unless($split->hasInvoice(), 404);

        return StoredInvoice::download(
            (string) $split->invoice_path,
            $split->invoiceLabel(),
            [StoredInvoice::BANK_PREFIX, StoredInvoice::COST_PREFIX],
        );
    }
}
