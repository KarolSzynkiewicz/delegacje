<?php

namespace App\Models;

use App\Models\Concerns\HasCostMpk;
use App\Support\CostMpk;
use App\Support\CostTaxonomy;
use App\Support\StoredInvoice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Podpozycja (dziecko) pozycji z wyciągu — własna kwota, P&L, FV i KSeF.
 */
class BankTransactionSplit extends Model
{
    use HasCostMpk;

    protected $fillable = [
        'bank_transaction_id',
        'amount',
        'name',
        'category',
        'concernable_type',
        'concernable_id',
        'mpk_type',
        'mpk_id',
        'mpk_manual',
        'period_year',
        'period_month',
        'notes',
        'invoice_path',
        'invoice_original_name',
        'position',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'period_year' => 'integer',
        'period_month' => 'integer',
        'position' => 'integer',
        'mpk_id' => 'integer',
        'mpk_manual' => 'boolean',
    ];

    public function bankTransaction(): BelongsTo
    {
        return $this->belongsTo(BankTransaction::class);
    }

    /** Rodzic z wyciągu. */
    public function parent(): BelongsTo
    {
        return $this->bankTransaction();
    }

    public function concernable(): MorphTo
    {
        return $this->morphTo();
    }

    public function concerns(): HasMany
    {
        return $this->hasMany(BankTransactionConcern::class, 'bank_transaction_split_id')->orderBy('id');
    }

    /**
     * @return list<array{type: ?string, id: ?int, label: string, url: ?string}>
     */
    public function concernItems(): array
    {
        return \App\Support\ConcernTags::itemsFor($this);
    }

    public function costLinks(): HasMany
    {
        return $this->hasMany(CostLink::class, 'bank_transaction_split_id');
    }

    public function activeCostLinks(): HasMany
    {
        return $this->costLinks()->where('status', '!=', CostLink::STATUS_REJECTED);
    }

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

    public function getCategoryLabelAttribute(): string
    {
        return CostTaxonomy::label($this->category);
    }

    public function resolvedMpkLabel(): ?string
    {
        return CostMpk::label($this);
    }

    public function concernableLabel(): ?string
    {
        $items = $this->concernItems();
        if ($items !== []) {
            return collect($items)->pluck('label')->implode(' · ');
        }

        return \App\Support\ConcernTags::label($this->concernable);
    }

    public function concernableUrl(): ?string
    {
        $target = $this->concernable;
        if (! $target) {
            return null;
        }

        return \App\Support\ConcernTags::url($target);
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
        ]);

        if ($previous && $previous !== $path) {
            StoredInvoice::delete($previous);
        }
    }

    public function clearInvoice(): void
    {
        $previous = $this->invoice_path;

        $this->update([
            'invoice_path' => null,
            'invoice_original_name' => null,
        ]);

        if ($previous) {
            StoredInvoice::delete($previous);
        }
    }

    public function label(): string
    {
        $name = trim((string) $this->name);

        return $name !== '' ? $name : 'Podpozycja '.($this->position + 1);
    }

    /**
     * Skąd wzięła się bieżąca kategoria P&L — na hover w UI.
     * Podpozycje nie mają osobnej flagi "ręcznie"; kategoria zgodna z kosztem
     * powiązanym na tej pozycji = dziedziczona, w przeciwnym razie — ręczna.
     */
    public function categorySourceLabel(): ?string
    {
        if (! $this->category) {
            return null;
        }

        $link = $this->activeCostLinks
            ->whereNotNull('cost_entry_id')
            ->where('status', CostLink::STATUS_CONFIRMED)
            ->first(fn (CostLink $link) => CostTaxonomy::normalizeLeaf($link->costEntry?->category) === $this->category);
        $sourceName = $link?->costEntry?->name;

        return $sourceName
            ? 'Kategoria odziedziczona z kosztu: '.$sourceName
            : 'Kategoria ustawiona ręcznie';
    }
}
