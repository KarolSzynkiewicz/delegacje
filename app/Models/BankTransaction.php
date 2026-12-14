<?php

namespace App\Models;

use App\Services\Bank\Mt940Parser;
use App\Support\CostTaxonomy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;

class BankTransaction extends Model
{
    public const DEBIT = 'D';

    public const CREDIT = 'C';

    public const INVOICE_DISK = 'local';

    protected $fillable = [
        'company_id',
        'bank_account_id',
        'bank_statement_import_id',
        'value_date',
        'entry_date',
        'debit_credit',
        'amount',
        'currency',
        'funds_code',
        'transaction_type',
        'customer_reference',
        'bank_reference',
        'supplementary_details',
        'information',
        'title',
        'counterparty_name',
        'counterparty_iban',
        'counterparty_account',
        'counterparty_bic',
        'fingerprint',
        'raw_61',
        'raw_86',
        'financially_irrelevant',
        'category',
        'concernable_type',
        'concernable_id',
        'classification_manual',
        'invoice_path',
        'invoice_original_name',
        'notes',
        'period_year',
        'period_month',
    ];

    protected $casts = [
        'value_date' => 'date',
        'entry_date' => 'date',
        'amount' => 'decimal:2',
        'financially_irrelevant' => 'boolean',
        'classification_manual' => 'boolean',
        'period_year' => 'integer',
        'period_month' => 'integer',
    ];

    public function periodKey(): ?string
    {
        if (! $this->period_year || ! $this->period_month) {
            return null;
        }

        return sprintf('%04d-%02d', $this->period_year, $this->period_month);
    }

    public function periodLabel(): string
    {
        if (! $this->period_year || ! $this->period_month) {
            return '—';
        }

        $months = CostEntry::monthOptions();

        return ($months[$this->period_month] ?? $this->period_month).' '.$this->period_year;
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(BankAccount::class);
    }

    public function import(): BelongsTo
    {
        return $this->belongsTo(BankStatementImport::class, 'bank_statement_import_id');
    }

    public function costLinks(): HasMany
    {
        return $this->hasMany(CostLink::class);
    }

    public function activeCostLinks(): HasMany
    {
        return $this->costLinks()->where('status', '!=', CostLink::STATUS_REJECTED);
    }

    public function splits(): HasMany
    {
        return $this->hasMany(BankTransactionSplit::class)->orderBy('position')->orderBy('id');
    }

    public function isSplit(): bool
    {
        if ($this->relationLoaded('splits')) {
            return $this->splits->count() >= 2;
        }

        return $this->splits()->count() >= 2;
    }

    public function concernable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Linie P&L: splity albo jedna syntetyczna z pól przelewu.
     *
     * @return Collection<int, BankTransactionSplit|self>
     */
    public function classificationLines(): Collection
    {
        $splits = $this->relationLoaded('splits')
            ? $this->splits
            : $this->splits()->with('concernable')->get();

        if ($splits->count() >= 2) {
            return $splits;
        }

        return collect([$this]);
    }

    /**
     * Zastąp podział. Wymaga ≥2 linii, suma kwot = amount przelewu.
     *
     * @param  list<array{
     *     amount: float|string,
     *     category?: ?string,
     *     concernable_type?: ?string,
     *     concernable_id?: ?int,
     *     period?: ?string,
     *     notes?: ?string,
     *     name?: ?string
     * }>  $lines
     */
    public function replaceSplits(array $lines): void
    {
        if (count($lines) < 2) {
            throw new InvalidArgumentException('Podział wymaga co najmniej dwóch części.');
        }

        $normalized = [];
        $sum = '0.00';
        foreach (array_values($lines) as $i => $line) {
            $amount = number_format((float) ($line['amount'] ?? 0), 2, '.', '');
            if (bccomp($amount, '0.00', 2) <= 0) {
                throw new InvalidArgumentException('Każda część musi mieć kwotę większą od zera.');
            }
            $sum = bcadd($sum, $amount, 2);

            $period = $line['period'] ?? null;
            $year = null;
            $month = null;
            if (is_string($period) && preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $period, $m)) {
                $year = (int) $m[1];
                $month = (int) $m[2];
            }

            $category = $line['category'] ?? null;
            if (is_string($category) && $category !== '' && ! CostTaxonomy::isValid($category)) {
                throw new InvalidArgumentException('Nieprawidłowa kategoria w części '.($i + 1).'.');
            }

            $name = isset($line['name']) ? trim((string) $line['name']) : '';

            $normalized[] = [
                'amount' => $amount,
                'name' => $name !== '' ? mb_substr($name, 0, 120) : null,
                'category' => filled($category) ? (string) $category : null,
                'concernable_type' => filled($line['concernable_type'] ?? null) ? (string) $line['concernable_type'] : null,
                'concernable_id' => ! empty($line['concernable_id']) ? (int) $line['concernable_id'] : null,
                'period_year' => $year,
                'period_month' => $month,
                'notes' => filled($line['notes'] ?? null) ? mb_substr(trim((string) $line['notes']), 0, 500) : null,
                'position' => $i,
            ];
        }

        $target = number_format((float) $this->amount, 2, '.', '');
        if (bccomp($sum, $target, 2) !== 0) {
            throw new InvalidArgumentException(
                "Suma części ({$sum}) musi równać się kwocie operacji ({$target} {$this->currency})."
            );
        }

        DB::transaction(function () use ($normalized) {
            $existing = $this->splits()->orderBy('position')->orderBy('id')->get();
            $parentInvoicePath = $this->invoice_path;
            $parentInvoiceName = $this->invoice_original_name;

            // Zachowaj dokumenty dzieci po pozycji (FK cost_links → nullOnDelete).
            $docsByPosition = $existing->mapWithKeys(fn (BankTransactionSplit $s) => [
                (int) $s->position => [
                    'invoice_path' => $s->invoice_path,
                    'invoice_original_name' => $s->invoice_original_name,
                ],
            ]);

            $this->splits()->delete();

            $created = collect();
            foreach ($normalized as $row) {
                $pos = (int) $row['position'];
                $docs = $docsByPosition->get($pos, [
                    'invoice_path' => null,
                    'invoice_original_name' => null,
                ]);
                $created->push($this->splits()->create(array_merge($row, $docs)));
            }

            // FV z rodzica → pierwsza podpozycja bez własnego pliku.
            if ($parentInvoicePath && $created->isNotEmpty()) {
                $first = $created->first();
                if (! $first->invoice_path) {
                    $first->forceFill([
                        'invoice_path' => $parentInvoicePath,
                        'invoice_original_name' => $parentInvoiceName,
                    ])->save();
                }
                $this->forceFill([
                    'invoice_path' => null,
                    'invoice_original_name' => null,
                ]);
            }

            // Parent = pozycja z wyciągu; P&L/docs siedzą na dzieciach.
            $this->forceFill([
                'category' => null,
                'concernable_type' => null,
                'concernable_id' => null,
                'classification_manual' => true,
            ])->save();
        });
    }

    /**
     * Podziel operację na 2 podpozycje (50/50) — od razu w tabeli, bez modala.
     */
    public function splitInHalf(): void
    {
        if ($this->isSplit()) {
            return;
        }

        $total = (float) $this->amount;
        $half = number_format(round($total / 2, 2), 2, '.', '');
        $rest = number_format($total - (float) $half, 2, '.', '');
        $period = $this->periodKey();
        $base = [
            'category' => $this->category,
            'concernable_type' => $this->concernable_type,
            'concernable_id' => $this->concernable_id,
            'period' => $period,
        ];

        $this->replaceSplits([
            array_merge($base, ['amount' => $half]),
            array_merge($base, [
                'amount' => $rest,
                'category' => null,
                'concernable_type' => null,
                'concernable_id' => null,
            ]),
        ]);
    }

    /**
     * Dodaj kolejną podpozycję z pustą kwotą do ręcznego wpisania.
     * Nie zabiera połowy z poprzedniej linii — saldo widać w stopce „pozostało”.
     */
    public function addChildSplit(): BankTransactionSplit
    {
        if (! $this->isSplit()) {
            $this->splitInHalf();
            $this->refresh();

            return $this->splits()->orderByDesc('position')->orderByDesc('id')->firstOrFail();
        }

        return DB::transaction(function () {
            $splits = $this->splits()->orderBy('position')->orderBy('id')->lockForUpdate()->get();
            $periodYear = $splits->last()?->period_year ?: $this->period_year;
            $periodMonth = $splits->last()?->period_month ?: $this->period_month;
            $position = ((int) $splits->max('position')) + 1;

            return $this->splits()->create([
                'amount' => '0.00',
                'name' => null,
                'category' => null,
                'concernable_type' => null,
                'concernable_id' => null,
                'period_year' => $periodYear,
                'period_month' => $periodMonth,
                'notes' => null,
                'position' => $position,
            ]);
        });
    }

    /**
     * Usuń jedną podpozycję. Gdy zostanie ≤1 dziecko — scal z powrotem do rodzica.
     */
    public function removeChildSplit(BankTransactionSplit $split): void
    {
        if ((int) $split->bank_transaction_id !== (int) $this->id) {
            throw new InvalidArgumentException('Podpozycja nie należy do tej operacji.');
        }

        DB::transaction(function () use ($split) {
            $split->costLinks()->delete();
            if ($split->hasInvoice()) {
                $split->clearInvoice();
            }
            $split->delete();

            $left = $this->splits()->count();
            if ($left <= 1) {
                $this->clearSplits();

                return;
            }

            $this->reindexSplitPositions();
        });
    }

    public function clearSplits(): void
    {
        DB::transaction(function () {
            $first = $this->splits()->orderBy('position')->orderBy('id')->first();
            $invoicePath = $first?->invoice_path;
            $invoiceName = $first?->invoice_original_name;

            if ($first && $invoicePath) {
                // Przenieś plik na rodzica przed usunięciem dziecka (bez kasowania dysku).
                $first->forceFill([
                    'invoice_path' => null,
                    'invoice_original_name' => null,
                ])->saveQuietly();
            }

            // Linki KSeF/koszt z dzieci: zostaw na rodzicu (split_id → null przez FK),
            // albo skasuj jeśli nie ma już podziału.
            CostLink::query()
                ->where('bank_transaction_id', $this->id)
                ->whereNotNull('bank_transaction_split_id')
                ->update(['bank_transaction_split_id' => null]);

            $this->splits()->delete();

            $fill = [
                'classification_manual' => true,
            ];
            if ($first) {
                $fill['category'] = $first->category;
                $fill['concernable_type'] = $first->concernable_type;
                $fill['concernable_id'] = $first->concernable_id;
                $fill['period_year'] = $first->period_year ?: $this->period_year;
                $fill['period_month'] = $first->period_month ?: $this->period_month;
            }
            if ($invoicePath && ! $this->invoice_path) {
                $fill['invoice_path'] = $invoicePath;
                $fill['invoice_original_name'] = $invoiceName;
            }
            $this->forceFill($fill)->save();
        });
    }

    private function reindexSplitPositions(): void
    {
        $this->splits()
            ->orderBy('position')
            ->orderBy('id')
            ->get()
            ->values()
            ->each(function (BankTransactionSplit $split, int $index) {
                if ((int) $split->position !== $index) {
                    $split->forceFill(['position' => $index])->saveQuietly();
                }
            });
    }

    public function getCategoryLabelAttribute(): string
    {
        return CostTaxonomy::label($this->category);
    }

    public function concernableLabel(): ?string
    {
        if (! $this->concernable) {
            return null;
        }

        return match (true) {
            $this->concernable instanceof Project => $this->concernable->name,
            $this->concernable instanceof Vehicle => $this->concernable->registration_number,
            $this->concernable instanceof Employee => $this->concernable->full_name,
            $this->concernable instanceof Accommodation => $this->concernable->name ?? ('Mieszkanie #'.$this->concernable->id),
            $this->concernable instanceof LogisticsEvent => 'Wyjazd #'.$this->concernable->id
                .($this->concernable->event_date ? ' · '.$this->concernable->event_date->format('Y-m-d') : ''),
            default => class_basename($this->concernable).' #'.$this->concernable->getKey(),
        };
    }

    public function concernableUrl(): ?string
    {
        $target = $this->concernable;
        if (! $target) {
            return null;
        }

        return match (true) {
            $target instanceof Project => route('projects.show', $target),
            $target instanceof Vehicle => route('vehicles.show', $target),
            $target instanceof Employee => route('employees.show', $target),
            $target instanceof Accommodation => route('accommodations.show', $target),
            default => null,
        };
    }

    public function hasInvoice(): bool
    {
        return filled($this->invoice_path);
    }

    public function invoiceLabel(): string
    {
        $name = trim((string) $this->invoice_original_name);

        return $name !== '' ? $name : 'faktura';
    }

    public function replaceInvoice(string $path, string $originalName): void
    {
        $previous = $this->invoice_path;

        $this->update([
            'invoice_path' => $path,
            'invoice_original_name' => $originalName,
            'classification_manual' => true,
        ]);

        if ($previous && $previous !== $path) {
            Storage::disk(self::INVOICE_DISK)->delete($previous);
        }
    }

    public function clearInvoice(): void
    {
        $previous = $this->invoice_path;

        $this->update([
            'invoice_path' => null,
            'invoice_original_name' => null,
            'classification_manual' => true,
        ]);

        if ($previous) {
            Storage::disk(self::INVOICE_DISK)->delete($previous);
        }
    }

    /**
     * Uzupełnia puste pola klasyfikacji z CostEntry (nie nadpisuje ręcznych).
     */
    public function absorbClassificationFrom(CostEntry $entry): void
    {
        if ($this->classification_manual) {
            return;
        }

        $updates = [];

        if (! $this->category) {
            $cat = CostTaxonomy::normalizeLeaf($entry->category);
            if ($cat) {
                $updates['category'] = $cat;
            }
        }

        if (! $this->concernable_type && $entry->concernable_type && $entry->concernable_id) {
            $updates['concernable_type'] = $entry->concernable_type;
            $updates['concernable_id'] = $entry->concernable_id;
        }

        if (! $this->financially_irrelevant && $entry->financially_irrelevant) {
            $updates['financially_irrelevant'] = true;
        }

        if (! $this->invoice_path && $entry->invoice_path) {
            $updates['invoice_path'] = $entry->invoice_path;
            $updates['invoice_original_name'] = $entry->invoice_original_name;
        }

        if ($updates !== []) {
            $this->forceFill($updates)->saveQuietly();
        }
    }

    public function isDebit(): bool
    {
        return $this->debit_credit === self::DEBIT;
    }

    public function signedAmount(): float
    {
        $amount = (float) $this->amount;

        return $this->isDebit() ? -$amount : $amount;
    }

    public function sideLabel(): string
    {
        return $this->isDebit() ? 'Obciążenie' : 'Uznanie';
    }

    public function sideBadgeVariant(): string
    {
        return $this->isDebit() ? 'danger' : 'success';
    }

    /**
     * @return array{
     *     information: ?string,
     *     operation_label: ?string,
     *     counterparty_name: ?string,
     *     counterparty_iban: ?string,
     *     counterparty_account: ?string,
     *     counterparty_bic: ?string
     * }
     */
    public function interpretedDetails(): array
    {
        $raw = (string) ($this->raw_86 ?: $this->information);

        return Mt940Parser::interpretInformation($raw);
    }

    /**
     * Tytuł wpisany ręcznie przy imporcie. Pusty oznacza „zostaw to, co dał wyciąg”.
     */
    public function customTitle(): ?string
    {
        $title = trim((string) $this->title);

        return $title !== '' ? $title : null;
    }

    /**
     * Opis odczytany z :86: / :61:, bez ręcznej poprawki.
     */
    public function statementInformation(): string
    {
        $parsed = $this->interpretedDetails();
        $info = trim((string) ($parsed['information'] ?: $this->information));
        // Gdy :86: ma tylko etykietę typu (karta/FX), nie udawaj, że to tytuł płatności.
        if ($info !== '' && $this->isGenericTypeDescription($info)) {
            return '—';
        }

        return $info !== '' ? $info : '—';
    }

    public function displayInformation(): string
    {
        return $this->customTitle() ?? $this->statementInformation();
    }

    public function displayCounterpartyName(): ?string
    {
        $parsed = $this->interpretedDetails();
        $name = $parsed['counterparty_name'] ?: $this->counterparty_name;
        // Stare importy: w nazwie siedział cały surowy :86: z kodami >00.
        if (is_string($name) && preg_match('/>\d{2}/', $name)) {
            $name = $parsed['counterparty_name'];
        }
        if (is_string($name) && $this->isGenericTypeDescription($name)) {
            return null;
        }

        return filled($name) ? (string) $name : null;
    }

    /**
     * Czytelny typ jak w apce banku („Transakcja kartą”), nie surowy SS53.
     */
    public function displayTypeLabel(): string
    {
        $parsed = $this->interpretedDetails();
        $operationLabel = trim((string) ($parsed['operation_label'] ?? ''));
        if ($operationLabel !== '') {
            return $this->humanizeTypeDescription($operationLabel);
        }

        $from86 = trim((string) ($parsed['information'] ?? ''));
        if ($from86 !== '' && $this->isGenericTypeDescription($from86)) {
            return $this->humanizeTypeDescription($from86);
        }

        $code = strtoupper((string) $this->transaction_type);
        // SS53 (funds+S53) / S53 / S052 / N052 → kanoniczny klucz.
        if (preg_match('/(?:^|[^A-Z])?(S{1,2}53|T53|T78|S?052|N?052|S?140|TRF)$/', $code, $m)) {
            $code = $m[1];
        }
        $code = match ($code) {
            'SS53' => 'S53',
            'S052', 'N052' => '052',
            'S140' => '140',
            default => $code,
        };

        return match ($code) {
            '052' => 'Transakcja kartą',
            'S53', '053', '53' => 'Przelew SEPA wysłany',
            'T53' => 'Przelew SEPA otrzymany',
            'T78', '078', '78' => 'Przelew SEPA Instant',
            '140' => 'Transakcja FX',
            'TRF', 'NTRF' => 'Przelew',
            default => $this->transaction_type ? 'Operacja '.$this->transaction_type : 'Operacja bankowa',
        };
    }

    /**
     * Klucz typu na liście. PDF-y trzymają zdanie banku w transaction_type,
     * więc „płatność kartą” i opłata za kartę schodzą do card, nie do surowego tekstu.
     */
    public function listTypeKey(): string
    {
        return match ($this->displayTypeLabel()) {
            'Transakcja kartą' => 'card',
            'Przelew SEPA wysłany', 'Przelew SEPA otrzymany' => 'sepa',
            'Przelew SEPA Instant' => 'sepa_instant',
            'Transakcja FX' => 'fx',
            'Przelew' => 'transfer',
            default => $this->listTypeKeyFromText((string) $this->transaction_type),
        };
    }

    /**
     * Krótka etykieta na liście: Karta, SEPA, Instant, FX, Przelew.
     */
    public function listTypeLabel(): string
    {
        return match ($this->listTypeKey()) {
            'card' => 'Karta',
            'sepa' => 'SEPA',
            'sepa_instant' => 'Instant',
            'fx' => 'FX',
            'transfer' => 'Przelew',
            default => trim((string) $this->transaction_type) !== ''
                ? trim((string) $this->transaction_type)
                : 'Inna',
        };
    }

    /**
     * Pełny opis typu z pliku, do dymka.
     */
    public function listTypeTitle(): string
    {
        $raw = trim((string) $this->transaction_type);
        $full = $this->displayTypeLabel();
        if ($raw === '' || $raw === $full || str_ends_with($full, $raw)) {
            return $full;
        }

        return $full."\n".$raw;
    }

    private function listTypeKeyFromText(string $text): string
    {
        $blob = mb_strtoupper(trim($text));
        if ($blob === '') {
            return 'other';
        }
        if (str_contains($blob, 'SEPA INST')) {
            return 'sepa_instant';
        }
        if (str_contains($blob, 'SEPA')) {
            return 'sepa';
        }
        if (preg_match('/KART|VISA|MASTERCARD|MAESTRO/u', $blob) === 1) {
            return 'card';
        }
        if (preg_match('/\bFX\b|WYMIANA WALUT/u', $blob) === 1) {
            return 'fx';
        }
        if (preg_match('/PRZELEW|VIREMENT|\bTRF\b/u', $blob) === 1) {
            return 'transfer';
        }

        return 'other';
    }

    public function displayCounterpartyIban(): ?string
    {
        $parsed = $this->interpretedDetails();
        $iban = preg_replace('/\s+/', '', (string) ($parsed['counterparty_iban'] ?: $this->counterparty_iban));

        return $iban !== '' ? $iban : null;
    }

    public function displayCounterpartyBic(): ?string
    {
        $parsed = $this->interpretedDetails();
        $bic = strtoupper(trim((string) ($parsed['counterparty_bic'] ?: $this->counterparty_bic)));

        return $bic !== '' ? $bic : null;
    }

    public function displayTitle(): string
    {
        $custom = $this->customTitle();
        if ($custom !== null) {
            return mb_substr($custom, 0, 80);
        }

        $name = $this->displayCounterpartyName();
        if ($name !== null) {
            return mb_substr($name, 0, 80);
        }

        $info = $this->displayInformation();
        if ($info !== '—') {
            return mb_substr(trim(preg_replace('/\s+/', ' ', $info) ?? ''), 0, 80);
        }

        return $this->displayTypeLabel();
    }

    /**
     * Główny opis wiersza listy: tytuł płatności, inaczej strona, inaczej typ.
     */
    public function displayPrimaryLabel(): string
    {
        $info = $this->displayInformation();
        if ($info !== '—') {
            return $info;
        }

        return $this->displayCounterpartyName() ?: $this->displayTypeLabel();
    }

    /**
     * Tytuł na liście — bez ogona SEPA/refów i z twardym limitem długości.
     */
    public function displayListPrimary(int $max = 42): string
    {
        return $this->shortenForList($this->displayPrimaryLabel(), $max);
    }

    private function shortenForList(string $text, int $max = 42): string
    {
        $clean = trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
        // VIR … /SEPA/0320… //+CEN… → zostaw czytelny początek.
        if (preg_match('/^(.*?)(?:\s*\/SEPA\/|\s*\/\/\+)/u', $clean, $m)) {
            $candidate = trim($m[1]);
            if (mb_strlen($candidate) >= 6) {
                $clean = $candidate;
            }
        }
        if (mb_strlen($clean) <= $max) {
            return $clean;
        }

        return rtrim(mb_substr($clean, 0, max(1, $max - 1))).'…';
    }

    /**
     * Wyciąg (np. karta) bez nazwy sklepu / tytułu płatności — tylko typ z :86:.
     */
    public function hasSparseStatementDetails(): bool
    {
        return $this->displayInformation() === '—'
            && $this->displayCounterpartyName() === null;
    }

    public function hasCounterpartyDetails(): bool
    {
        $details = $this->interpretedDetails();

        return $this->displayCounterpartyName() !== null
            || filled($details['counterparty_iban'] ?: $this->counterparty_iban)
            || filled($this->counterparty_account)
            || filled($this->counterparty_bic);
    }

    private function isGenericTypeDescription(string $info): bool
    {
        $normalized = mb_strtoupper(trim($info));

        return (bool) preg_match(
            '/^(TRANS\.?\s*BEZGOT|KART[AĄ]\s*DEBET|PRZELEW SEPA|FX OTRZYMANY|FX WYS)/u',
            $normalized
        );
    }

    private function humanizeTypeDescription(string $info): string
    {
        $normalized = mb_strtoupper(trim($info));

        return match (true) {
            str_contains($normalized, 'KART') => 'Transakcja kartą',
            str_contains($normalized, 'SEPA INST') => 'Przelew SEPA Instant',
            str_contains($normalized, 'SEPA WYS') => 'Przelew SEPA wysłany',
            str_contains($normalized, 'SEPA OTR') => 'Przelew SEPA otrzymany',
            str_contains($normalized, 'FX') => 'Transakcja FX',
            default => mb_substr(trim($info), 0, 80),
        };
    }
}
