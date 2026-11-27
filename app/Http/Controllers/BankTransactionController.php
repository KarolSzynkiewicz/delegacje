<?php

namespace App\Http\Controllers;

use App\Models\BankTransaction;
use App\Models\BankTransactionSplit;
use Illuminate\Support\Facades\Storage;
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
            'costLinks' => fn ($q) => $q->with([
                'ksefInvoice:id,invoice_number,seller_name,gross_amount,currency',
                'costEntry:id,name,source_type',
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

        $disk = Storage::disk(BankTransaction::INVOICE_DISK);
        abort_unless($disk->exists($bankTransaction->invoice_path), 404);

        return $disk->download(
            $bankTransaction->invoice_path,
            $bankTransaction->invoiceLabel()
        );
    }

    public function splitInvoice(BankTransaction $bankTransaction, BankTransactionSplit $split): StreamedResponse
    {
        abort_unless((int) $split->bank_transaction_id === (int) $bankTransaction->id, 404);
        abort_unless($split->hasInvoice(), 404);

        $disk = Storage::disk(BankTransaction::INVOICE_DISK);
        abort_unless($disk->exists($split->invoice_path), 404);

        return $disk->download(
            $split->invoice_path,
            $split->invoiceLabel()
        );
    }
}
