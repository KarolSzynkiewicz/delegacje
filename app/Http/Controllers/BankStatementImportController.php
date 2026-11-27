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
    public const PENDING_SESSION_KEY = 'mt940_pending_import';

    public function create(Request $request): View
    {
        $pending = $request->session()->get(self::PENDING_SESSION_KEY);

        return view('bank-statements.import', [
            'companies' => Company::query()->orderBy('name')->get(['id', 'name', 'nip']),
            'selectedCompanyId' => $request->integer('company') ?: null,
            'pending' => is_array($pending) ? $pending : null,
            'recentImports' => BankStatementImport::query()
                ->with(['company:id,name', 'bankAccount:id,name,iban,account_identification'])
                ->latest('imported_at')
                ->limit(10)
                ->get(),
        ]);
    }

    public function store(Request $request, Mt940Importer $importer): RedirectResponse
    {
        $pending = $request->session()->get(self::PENDING_SESSION_KEY);
        $hasPending = is_array($pending) && filled($pending['content'] ?? null);

        $validated = $request->validate([
            'company_id' => ['nullable', 'integer', 'exists:companies,id'],
            'mt940_file' => [$hasPending ? 'nullable' : 'required', 'file', 'max:10240'],
            'cancel_pending' => ['nullable', 'boolean'],
        ], [], [
            'company_id' => 'spółka',
            'mt940_file' => 'plik MT940',
        ]);

        if ($request->boolean('cancel_pending')) {
            $request->session()->forget(self::PENDING_SESSION_KEY);

            return redirect()
                ->route('bank-statements.import')
                ->with('warning', 'Anulowano oczekujący import.');
        }

        if ($request->hasFile('mt940_file')) {
            $file = $request->file('mt940_file');
            $content = (string) file_get_contents($file->getRealPath());
            $filename = $file->getClientOriginalName();
            $request->session()->forget(self::PENDING_SESSION_KEY);
            $hasPending = false;
            $pending = null;
        } else {
            $content = (string) $pending['content'];
            $filename = (string) ($pending['filename'] ?? 'wyciag.mt940');
        }

        try {
            $preview = $importer->previewAccounts($content);
        } catch (InvalidArgumentException $e) {
            $request->session()->forget(self::PENDING_SESSION_KEY);

            return back()->withInput()->withErrors(['mt940_file' => $e->getMessage()]);
        }

        $unmatched = array_values(array_filter($preview, fn (array $row) => $row['account'] === null));
        $matched = array_values(array_filter($preview, fn (array $row) => $row['account'] !== null));

        $company = null;
        if (! empty($validated['company_id'])) {
            $company = Company::query()->findOrFail((int) $validated['company_id']);
        }

        if ($unmatched !== [] && $company === null) {
            $request->session()->put(self::PENDING_SESSION_KEY, [
                'content' => $content,
                'filename' => $filename,
                'accounts' => array_map(static fn (array $row) => [
                    'account_identification' => $row['account_identification'],
                    'currency' => $row['currency'],
                    'transaction_count' => $row['transaction_count'],
                    'matched' => $row['account'] !== null,
                    'company_name' => $row['account']?->company?->name,
                    'bank_label' => $row['account']?->shortLabel(),
                ], $preview),
            ]);

            return redirect()
                ->route('bank-statements.import')
                ->with('warning', 'Nie znaleziono rachunku w systemie — wybierz spółkę, a utworzymy dla niej nowy rachunek z tego pliku.');
        }

        if ($company === null && $matched !== []) {
            $companyIds = collect($matched)
                ->map(fn (array $row) => (int) $row['account']->company_id)
                ->unique()
                ->values();
            if ($companyIds->count() === 1) {
                $company = Company::query()->findOrFail($companyIds->first());
            }
        }

        // Fallback: gdy wszystkie rachunki znane, importer i tak weźmie właściciela z konta.
        if ($company === null && $unmatched === [] && $matched !== []) {
            $company = $matched[0]['account']->company;
        }

        if ($company === null) {
            return back()->withInput()->withErrors([
                'company_id' => 'Wybierz spółkę, dla której utworzyć rachunek z pliku.',
            ]);
        }

        try {
            $imports = $importer->importString(
                $content,
                $company,
                $request->user(),
                $filename,
                null,
            );
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->withErrors(['mt940_file' => $e->getMessage()]);
        } catch (\Throwable $e) {
            report($e);

            return back()->withInput()->withErrors(['mt940_file' => 'Nie udało się zaimportować pliku: '.$e->getMessage()]);
        }

        $request->session()->forget(self::PENDING_SESSION_KEY);

        return $this->redirectAfterImport($imports, $company);
    }

    /**
     * @param  list<BankStatementImport>  $imports
     */
    private function redirectAfterImport(array $imports, Company $company): RedirectResponse
    {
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
