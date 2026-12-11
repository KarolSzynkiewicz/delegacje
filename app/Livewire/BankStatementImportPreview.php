<?php

namespace App\Livewire;

use App\Http\Controllers\BankStatementImportController;
use App\Models\BankAccount;
use App\Models\BankStatementImport;
use App\Models\Company;
use App\Services\Bank\Mt940Importer;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Livewire\Component;

class BankStatementImportPreview extends Component
{
    public const TITLE_MAX = 255;

    public string $filename = '';

    public string $companyName = '';

    /** @var list<array<string, mixed>> */
    public array $rows = [];

    /** @var list<array{account_identification: string, label: string, currency: string}> */
    public array $accounts = [];

    /** @var list<array{uid: string, account_identification: string, value_date: string, debit_credit: string, amount: string, title: string}> */
    public array $manual = [];

    public ?string $formError = null;

    public bool $loaded = false;

    public function mount(): void
    {
        $this->authorizeImport();
        $pending = $this->pending();
        if ($pending === null || empty($pending['ready']) || ! $this->pendingHasContent($pending)) {
            return;
        }

        $this->filename = (string) ($pending['filename'] ?? 'wyciag.mt940');
        $this->rows = array_map(
            fn (array $row) => $this->clampPreviewRow($row),
            array_values($pending['rows'] ?? [])
        );
        $this->accounts = array_values($pending['accounts'] ?? []);
        $this->companyName = (string) (Company::query()->whereKey($pending['company_id'] ?? 0)->value('name') ?? '');
        $this->loaded = true;
    }

    public function addManual(): void
    {
        $this->authorizeImport();
        $account = $this->accounts[0]['account_identification'] ?? ($this->rows[0]['account_identification'] ?? '');
        if ($account === '') {
            $this->formError = 'W pliku nie ma rachunku, do którego da się dopisać operację.';

            return;
        }

        $this->formError = null;
        $this->manual[] = [
            'uid' => (string) Str::uuid(),
            'account_identification' => $account,
            'value_date' => now()->toDateString(),
            'debit_credit' => 'D',
            'amount' => '',
            'title' => '',
        ];
    }

    public function removeManual(int $index): void
    {
        $this->authorizeImport();
        unset($this->manual[$index]);
        $this->manual = array_values($this->manual);
    }

    public function cancel(): void
    {
        $this->authorizeImport();
        $this->forgetPending();
        $this->redirect(route('bank-statements.import'));
    }

    public function confirm(Mt940Importer $importer): void
    {
        $this->authorizeImport();
        $this->formError = null;

        $pending = $this->pending();
        if ($pending === null || empty($pending['ready']) || ! $this->pendingHasContent($pending)) {
            $this->formError = 'Podgląd wygasł — wgraj plik jeszcze raz.';

            return;
        }

        if ($error = $this->validateEdits()) {
            $this->formError = $error;

            return;
        }

        $company = Company::query()->find($pending['company_id'] ?? 0);
        if ($company === null) {
            $this->formError = 'Nie znaleziono spółki dla tego importu.';

            return;
        }

        try {
            $content = BankStatementImportController::pendingContent($pending);
            if ($content === null || $content === '') {
                $this->formError = 'Podgląd wygasł albo plik tymczasowy zniknął — wgraj plik jeszcze raz.';

                return;
            }

            $fallbackId = (int) ($pending['intended_account_id'] ?? 0);
            $fallback = $fallbackId > 0
                ? BankAccount::query()->find($fallbackId)
                : null;

            $imports = $importer->importString(
                $content,
                $company,
                auth()->user(),
                (string) ($pending['filename'] ?? null),
                null,
                $fallback,
                $this->rows,
            );
            $titles = $importer->applyTitleEdits($this->rows);
            $manual = $importer->addManualLines($imports, $this->preparedManual());
        } catch (InvalidArgumentException $e) {
            $this->formError = $e->getMessage();

            return;
        } catch (\Throwable $e) {
            report($e);
            $this->formError = 'Nie udało się zapisać importu: '.$e->getMessage();

            return;
        }

        $this->forgetPending();

        [$level, $message] = $this->summary($imports, $titles, $manual);
        try {
            if (session()->isStarted()) {
                session()->flash($level, $message);
            }
        } catch (\Throwable) {
            // Żądanie bez sesji (test komponentu) i tak niesie przekierowanie.
        }

        $this->redirect($level === 'success'
            ? route('bank-transactions.index', ['company' => $company->id])
            : route('bank-statements.import', ['company' => $company->id]));
    }

    public function confirmLabel(): string
    {
        $new = $this->statusCount('new') + count($this->manual);
        $enrich = collect($this->rows)
            ->filter(fn (array $row) => ($row['match_status'] ?? '') === 'enrich' && ! empty($row['apply_enrich']))
            ->count();

        if ($new === 0 && $enrich === 0) {
            return 'Zatwierdź podgląd';
        }

        $parts = [];
        if ($new > 0) {
            $parts[] = $new.' '.($new === 1 ? 'nową' : 'nowych');
        }
        if ($enrich > 0) {
            $parts[] = $enrich.' '.($enrich === 1 ? 'wzbogacenie' : 'wzbogaceń');
        }

        return 'Importuj '.implode(' + ', $parts);
    }

    public function render()
    {
        return view('livewire.bank-statement-import-preview', [
            'newCount' => $this->statusCount('new'),
            'sameCount' => $this->statusCount('same'),
            'enrichCount' => $this->statusCount('enrich'),
            'truncatedCount' => collect($this->rows)->filter(
                fn (array $row) => ! empty($row['title_truncated'])
                    || mb_strlen((string) ($row['suggested'] ?? '')) > self::TITLE_MAX
            )->count(),
            'severalAccounts' => collect($this->rows)->pluck('account_identification')->unique()->count() > 1
                || count($this->accounts) > 1,
            'confirmLabel' => $this->confirmLabel(),
        ]);
    }

    private function statusCount(string $status): int
    {
        return collect($this->rows)->filter(function (array $row) use ($status) {
            $resolved = $row['match_status'] ?? (($row['exists'] ?? false) ? 'same' : 'new');

            return $resolved === $status;
        })->count();
    }

    private function authorizeImport(): void
    {
        $user = auth()->user();
        abort_unless($user !== null && $user->hasPermission('bank-statements.update'), 403);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function pending(): ?array
    {
        try {
            $pending = session(BankStatementImportController::PENDING_SESSION_KEY);
        } catch (\Throwable) {
            $pending = null;
        }

        if (is_array($pending) && ! empty($pending['ready']) && $this->pendingHasContent($pending)) {
            return $pending;
        }

        $userId = auth()->id();
        if (! $userId) {
            return null;
        }

        $cached = Cache::get(BankStatementImportController::previewCacheKey((int) $userId));

        return is_array($cached) && ! empty($cached['ready']) && $this->pendingHasContent($cached)
            ? $cached
            : null;
    }

    /**
     * @param  array<string, mixed>  $pending
     */
    private function pendingHasContent(array $pending): bool
    {
        $content = BankStatementImportController::pendingContent($pending);

        return $content !== null && $content !== '';
    }

    private function forgetPending(): void
    {
        $pending = null;
        try {
            $pending = session(BankStatementImportController::PENDING_SESSION_KEY);
        } catch (\Throwable) {
            // Testy Livewire wołają komponent bez middleware sesji.
        }

        if (! is_array($pending)) {
            $userId = auth()->id();
            if ($userId) {
                $cached = Cache::get(BankStatementImportController::previewCacheKey((int) $userId));
                $pending = is_array($cached) ? $cached : null;
            }
        }

        BankStatementImportController::forgetPendingStorage(is_array($pending) ? $pending : null);

        try {
            session()->forget(BankStatementImportController::PENDING_SESSION_KEY);
        } catch (\Throwable) {
            // Testy Livewire wołają komponent bez middleware sesji.
        }

        $userId = auth()->id();
        if ($userId) {
            Cache::forget(BankStatementImportController::previewCacheKey((int) $userId));
        }
    }

    private function validateEdits(): ?string
    {
        foreach ($this->rows as $i => $row) {
            $this->rows[$i] = $this->clampPreviewRow($row);
        }

        $allowed = collect($this->accounts)->pluck('account_identification')
            ->merge(collect($this->rows)->pluck('account_identification'))
            ->filter()
            ->all();

        foreach ($this->manual as $index => $row) {
            if (! in_array($row['account_identification'] ?? '', $allowed, true)) {
                return 'Dopisana operacja wskazuje rachunek spoza pliku.';
            }
            if (! in_array($row['debit_credit'] ?? '', ['D', 'C'], true)) {
                return 'Wybierz obciążenie albo uznanie.';
            }
            if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($row['value_date'] ?? ''))) {
                return 'Podaj datę dopisanej operacji.';
            }
            if ($this->normalizeAmount((string) ($row['amount'] ?? '')) === null) {
                return 'Podaj kwotę dopisanej operacji (wiersz '.($index + 1).').';
            }
            $this->manual[$index]['title'] = $this->clampTitle((string) ($row['title'] ?? ''));
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function clampPreviewRow(array $row): array
    {
        $title = (string) ($row['title'] ?? '');
        $suggested = (string) ($row['suggested'] ?? '');
        if ($suggested === '' && mb_strlen(trim($title)) > self::TITLE_MAX) {
            $suggested = trim($title);
            $row['suggested'] = $suggested;
        }

        $clamped = $this->clampTitle($title);
        if ($clamped !== trim($title)) {
            $row['title_truncated'] = true;
        }
        $row['title'] = $clamped;

        $original = (string) ($row['original'] ?? '');
        if (mb_strlen(trim($original)) > self::TITLE_MAX) {
            $row['original'] = $this->clampTitle($original);
            $row['title_truncated'] = true;
        }

        if (mb_strlen(trim($suggested)) > self::TITLE_MAX) {
            $row['title_truncated'] = true;
        }

        return $row;
    }

    private function clampTitle(string $title): string
    {
        $title = trim($title);

        return $title === '' ? '' : mb_substr($title, 0, self::TITLE_MAX);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function preparedManual(): array
    {
        return array_map(function (array $row) {
            $row['amount'] = $this->normalizeAmount((string) $row['amount']);

            return $row;
        }, $this->manual);
    }

    private function normalizeAmount(string $raw): ?string
    {
        $raw = str_replace([' ', "\u{00A0}"], '', trim($raw));
        $raw = str_replace(',', '.', $raw);
        if (! preg_match('/^\d{1,13}(?:\.\d{1,2})?$/', $raw)) {
            return null;
        }
        if (! str_contains($raw, '.')) {
            return $raw.'.00';
        }
        $decimals = strlen(substr(strrchr($raw, '.'), 1));

        return $decimals === 1 ? $raw.'0' : $raw;
    }

    /**
     * @param  list<BankStatementImport>  $imports
     * @return array{0: string, 1: string}
     */
    private function summary(array $imports, int $titles, int $manual): array
    {
        $imports = collect($imports);
        // Przy multi-rachunek ten sam SHA może „skipnąć” jeden rachunek i realnie
        // zaimportować drugi — nie wolno sumować historycznego created_count ze skipów.
        $active = $imports->reject(
            fn (BankStatementImport $import) => (bool) $import->getAttribute('skipped_duplicate_file')
        );
        $sameFile = $imports->isNotEmpty() && $active->isEmpty();
        $created = (int) $active->sum(fn (BankStatementImport $import) => (int) ($import->created_count ?? 0));
        $duplicates = (int) $active->sum(fn (BankStatementImport $import) => (int) ($import->duplicate_count ?? 0));
        $enriched = (int) $active->sum(fn (BankStatementImport $import) => (int) ($import->getAttribute('enriched_count') ?? 0));

        if ($created === 0 && $manual === 0 && $titles === 0 && $enriched === 0) {
            if ($sameFile) {
                $when = $imports
                    ->map(fn (BankStatementImport $import) => $import->imported_at?->format('Y-m-d H:i'))
                    ->filter()
                    ->unique()
                    ->values();
                $whenLabel = $when->count() === 1
                    ? $when->first()
                    : ($when->isNotEmpty() ? $when->implode(', ') : null);

                return ['warning', 'Ten plik był już zaimportowany'.($whenLabel ? " ({$whenLabel})" : '').' — nic nie dodano.'];
            }

            if ($duplicates > 0) {
                return ['warning', "Żadnych nowych operacji — wszystkie {$duplicates} "
                    .($duplicates === 1 ? 'pozycja była' : 'pozycji było')
                    .' już w systemie.'];
            }

            return ['warning', 'Nic nie dodano.'];
        }

        $parts = [];
        if ($created > 0) {
            $parts[] = "nowych {$created}";
        }
        if ($enriched > 0) {
            $parts[] = "wzbogaconych {$enriched}";
        }
        if ($manual > 0) {
            $parts[] = "dopisanych ręcznie {$manual}";
        }
        if ($titles > 0) {
            $parts[] = "poprawionych tytułów {$titles}";
        }
        if ($duplicates > 0) {
            $parts[] = "już było {$duplicates}";
        }

        return ['success', 'Zaimportowano: '.implode(', ', $parts).'.'];
    }
}
