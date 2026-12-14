<?php

namespace App\Support\Export;

use App\Models\BankAccount;
use App\Models\BankTransaction;

final class BankTransactionCsv
{
    /**
     * @return list<string>
     */
    public static function headers(): array
    {
        return [
            'ID',
            'Data waluty',
            'Data księgowania',
            'Strona',
            'Kwota',
            'Kwota ze znakiem',
            'Waluta',
            'Spółka',
            'NIP spółki',
            'Konto — nazwa',
            'Konto — IBAN',
            'Konto — identyfikator',
            'Bank — kod',
            'Bank — nazwa',
            'Waluta konta',
            'Import — format',
            'Import — format (kod)',
            'Import — plik',
            'Import — nr wyciągu',
            'Import — referencja',
            'Import — data',
            'Kontrahent',
            'Kontrahent IBAN',
            'Kontrahent rachunek',
            'Kontrahent BIC',
            'Tytuł (ręczny)',
            'Opis / information',
            'Wyświetlany opis',
            'Typ operacji',
            'Ref. klienta',
            'Ref. banku',
            'Szczegóły uzupełniające',
            'Kategoria',
            'Nieistotne',
            'Okres P&L',
            'Notatki',
            'Fingerprint',
            'Raw 61',
            'Raw 86',
        ];
    }

    /**
     * @return list<mixed>
     */
    public static function map(BankTransaction $tx): array
    {
        $account = $tx->bankAccount;
        $import = $tx->import;
        $bankCode = $account?->bank_code;

        return [
            $tx->id,
            $tx->value_date?->format('Y-m-d') ?? '',
            $tx->entry_date?->format('Y-m-d') ?? '',
            $tx->debit_credit === BankTransaction::DEBIT ? 'Obciążenie' : 'Uznanie',
            number_format((float) $tx->amount, 2, ',', ''),
            number_format($tx->signedAmount(), 2, ',', ''),
            $tx->currency,
            $tx->company?->name ?? '',
            $tx->company?->nip ?? '',
            $account?->name ?? '',
            $account?->iban ?? '',
            $account?->account_identification ?? '',
            $bankCode ?? '',
            BankAccount::bankNameForCode($bankCode) ?? '',
            $account?->currency ?? '',
            $import?->formatLabel() ?? '',
            $import?->format ?? '',
            $import?->original_filename ?? '',
            $import?->statement_number ?? '',
            $import?->transaction_reference ?? '',
            $import?->imported_at?->format('Y-m-d H:i') ?? '',
            $tx->counterparty_name ?? '',
            $tx->counterparty_iban ?? '',
            $tx->counterparty_account ?? '',
            $tx->counterparty_bic ?? '',
            $tx->title ?? '',
            $tx->information ?? '',
            $tx->displayInformation(),
            $tx->transaction_type ?? '',
            $tx->customer_reference ?? '',
            $tx->bank_reference ?? '',
            $tx->supplementary_details ?? '',
            $tx->category ?? '',
            $tx->financially_irrelevant ? 'tak' : 'nie',
            $tx->periodKey() ?? '',
            $tx->notes ?? '',
            $tx->fingerprint,
            $tx->raw_61 ?? '',
            $tx->raw_86 ?? '',
        ];
    }
}
