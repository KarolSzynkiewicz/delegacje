<?php

namespace App\Http\Controllers;

use App\Models\BankAccount;
use App\Models\BankStatementImport;
use App\Models\Company;
use App\Services\Bank\Mt940Importer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use InvalidArgumentException;

class BankStatementImportController extends Controller
{
    public function create(Request $request): View
    {
        $companyId = $request->integer('company') ?: null;

        $accounts = BankAccount::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'company_id', 'name', 'iban', 'account_identification', 'bank_code', 'currency']);

        return view('bank-statements.import', [
            'companies' => Company::query()->orderBy('name')->get(['id', 'name', 'nip']),
            'accountsByCompany' => $accounts
                ->groupBy(fn (BankAccount $account) => (string) $account->company_id)
                ->map(fn ($group) => $group->map(fn (BankAccount $account) => [
                    'id' => $account->id,
                    'label' => $account->filterLabel(),
                ])->values())
                ->all(),
            'selectedCompanyId' => $companyId,
            'recentImports' => BankStatementImport::query()
                ->with(['company:id,name', 'bankAccount:id,name,iban,account_identification'])
                ->latest('imported_at')
                ->limit(10)
                ->get(),
        ]);
    }

    public function store(Request $request, Mt940Importer $importer): RedirectResponse
    {
        $validated = $request->validate([
            'company_id' => ['required', 'integer', 'exists:companies,id'],
            'bank_account_id' => ['nullable', 'integer', 'exists:bank_accounts,id'],
            'mt940_file' => ['required', 'file', 'max:10240'],
        ], [], [
            'company_id' => 'spółka',
            'bank_account_id' => 'konto',
            'mt940_file' => 'plik MT940',
        ]);

        $company = Company::query()->findOrFail($validated['company_id']);
        $account = null;
        if (! empty($validated['bank_account_id'])) {
            $account = BankAccount::query()
                ->where('company_id', $company->id)
                ->findOrFail($validated['bank_account_id']);
        }

        $file = $request->file('mt940_file');
        $content = (string) file_get_contents($file->getRealPath());

        try {
            $imports = $importer->importString(
                $content,
                $company,
                $request->user(),
                $file->getClientOriginalName(),
                $account,
            );
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->withErrors(['mt940_file' => $e->getMessage()]);
        } catch (\Throwable $e) {
            report($e);

            return back()->withInput()->withErrors(['mt940_file' => 'Nie udało się zaimportować pliku: '.$e->getMessage()]);
        }

        $imports = collect($imports);
        $sameFile = $imports->isNotEmpty() && $imports->every(
            fn (BankStatementImport $import) => (bool) $import->getAttribute('skipped_duplicate_file')
        );

        if ($sameFile) {
            $txCount = (int) $imports->sum('transaction_count');
            $when = $imports
                ->map(fn (BankStatementImport $import) => $import->imported_at?->format('Y-m-d H:i'))
                ->filter()
                ->unique()
                ->values();
            $whenLabel = $when->count() === 1
                ? $when->first()
                : ($when->isNotEmpty() ? $when->implode(', ') : null);

            $message = $txCount > 0
                ? "Ten plik był już zaimportowany".($whenLabel ? " ({$whenLabel})" : '')
                    .". {$txCount} ".($txCount === 1 ? 'operacja jest' : 'operacji jest')
                    .' już w systemie — nic nie dodano.'
                : 'Ten plik był już zaimportowany — nic nie dodano.';

            return redirect()
                ->route('bank-statements.import', ['company' => $company->id])
                ->with('warning', $message);
        }

        $created = (int) $imports->sum(
            fn (BankStatementImport $import) => (int) ($import->created_count ?? 0)
        );
        $duplicates = (int) $imports->sum(
            fn (BankStatementImport $import) => (int) ($import->duplicate_count ?? 0)
        );
        $txCount = (int) $imports->sum('transaction_count');

        if ($created === 0 && $duplicates > 0) {
            $message = "Żadnych nowych operacji — wszystkie {$duplicates} "
                .($duplicates === 1 ? 'pozycja była' : 'pozycji było')
                .' już w systemie (ten sam fingerprint).';

            return redirect()
                ->route('bank-statements.import', ['company' => $company->id])
                ->with('warning', $message);
        }

        $message = "Zaimportowano {$txCount} operacji (nowych {$created}"
            .($duplicates > 0 ? ", duplikatów {$duplicates}" : '')
            .').';

        return redirect()
            ->route('bank-transactions.index', ['company' => $company->id])
            ->with('success', $message);
    }
}
