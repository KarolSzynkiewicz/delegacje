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

    public static function previewCacheKey(int $userId): string
    {
        return 'mt940-preview:'.$userId;
    }

    public function create(Request $request): View
    {
        $pending = $request->session()->get(self::PENDING_SESSION_KEY);
        $pending = is_array($pending) ? $pending : null;
        $intendedId = $request->integer('account') ?: (int) ($pending['intended_account_id'] ?? 0);

        return view('bank-statements.import', [
            'companies' => Company::query()->orderBy('name')->get(['id', 'name', 'nip']),
            'selectedCompanyId' => $request->integer('company') ?: null,
            'intendedAccount' => $intendedId > 0 ? BankAccount::query()->find($intendedId) : null,
            'pending' => $pending,
            'previewReady' => is_array($pending) && ! empty($pending['ready']) && filled($pending['content'] ?? null),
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
            'intended_account_id' => ['nullable', 'integer', 'exists:bank_accounts,id'],
            'mt940_file' => [$hasPending ? 'nullable' : 'required', 'file', 'max:20480'],
            'cancel_pending' => ['nullable', 'boolean'],
        ], [], [
            'company_id' => 'spółka',
            'mt940_file' => 'plik wyciągu',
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

        $intended = $this->intendedAccount($request, is_array($pending) ? $pending : null);

        try {
            $preview = $importer->previewAccounts($content, $intended);
        } catch (InvalidArgumentException $e) {
            $request->session()->forget(self::PENDING_SESSION_KEY);

            return back()->withInput()->withErrors(['mt940_file' => $e->getMessage()]);
        }

        $unmatched = array_values(array_filter($preview, fn (array $row) => $row['account'] === null));
        $matched = array_values(array_filter($preview, fn (array $row) => $row['account'] !== null));
        $accountNotice = $this->accountNotice($intended, $preview);

        $company = null;
        if (! empty($validated['company_id'])) {
            $company = Company::query()->findOrFail((int) $validated['company_id']);
        }

        if ($unmatched !== [] && $company === null) {
            $request->session()->put(self::PENDING_SESSION_KEY, [
                'content' => $content,
                'filename' => $filename,
                'intended_account_id' => $intended?->id,
                'account_notice' => $accountNotice,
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

        return $this->stagePreview($request, $importer, $content, $filename, $company, $intended, $accountNotice);
    }

    private function intendedAccount(Request $request, ?array $pending): ?BankAccount
    {
        $id = $request->integer('intended_account_id') ?: (int) ($pending['intended_account_id'] ?? 0);

        return $id > 0 ? BankAccount::query()->find($id) : null;
    }

    /**
     * @param  list<array<string, mixed>>  $preview
     */
    private function accountNotice(?BankAccount $intended, array $preview): ?string
    {
        if ($intended === null || $preview === []) {
            return null;
        }

        $known = array_values(array_filter([
            BankAccount::normalizeAccountId((string) $intended->account_identification),
            $intended->iban ? BankAccount::normalizeAccountId((string) $intended->iban) : null,
        ]));
        $fileIds = [];
        $labels = [];
        foreach ($preview as $row) {
            $id = BankAccount::normalizeAccountId((string) $row['account_identification']);
            $fileIds[] = $id;
            $labels[] = $row['account']?->shortLabel() ?? $id;
        }

        foreach ($fileIds as $fileId) {
            if ($fileId === '' || in_array($fileId, $known, true)) {
                return null;
            }
            foreach ($known as $knownId) {
                if ($knownId !== '' && (str_contains($knownId, $fileId) || str_contains($fileId, $knownId))) {
                    return null;
                }
            }
        }

        $clicked = $intended->shortLabel();
        $where = implode(', ', array_unique($labels));

        return "Kliknąłeś import przy {$clicked}, ale ten plik jest z {$where}. Operacje nie zamkną rachunku, przy którym kliknąłeś — trafią na numer z pliku.";
    }

    private function stagePreview(
        Request $request,
        Mt940Importer $importer,
        string $content,
        string $filename,
        Company $company,
        ?BankAccount $intended = null,
        ?string $accountNotice = null,
    ): RedirectResponse {
        try {
            $rows = $importer->previewLines($content, $intended);
            $accounts = array_map(static function (array $row) {
                return [
                    'account_identification' => $row['account_identification'],
                    'label' => $row['account']?->shortLabel() ?? $row['account_identification'],
                    'currency' => $row['currency'],
                ];
            }, $importer->previewAccounts($content, $intended));
        } catch (InvalidArgumentException $e) {
            $request->session()->forget(self::PENDING_SESSION_KEY);

            return back()->withInput()->withErrors(['mt940_file' => $e->getMessage()]);
        }

        $request->session()->put(self::PENDING_SESSION_KEY, [
            'content' => $content,
            'filename' => $filename,
            'company_id' => $company->id,
            'intended_account_id' => $intended?->id,
            'account_notice' => $accountNotice,
            'ready' => true,
            'rows' => $rows,
            'accounts' => $accounts,
        ]);

        return redirect()->route('bank-statements.import', ['company' => $company->id]);
    }
}
