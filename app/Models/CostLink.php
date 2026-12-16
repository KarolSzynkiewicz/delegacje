<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Alokacja między wyciągiem, fakturą KSeF i pozycją rejestru kosztów.
 * Kwota może być częścią większej pozycji (1 FV → wiele kosztów itd.).
 */
class CostLink extends Model
{
    public const STATUS_PROPOSED = 'proposed';

    public const STATUS_CONFIRMED = 'confirmed';

    public const STATUS_REJECTED = 'rejected';

    protected $fillable = [
        'company_id',
        'bank_transaction_id',
        'bank_transaction_split_id',
        'ksef_invoice_id',
        'cost_entry_id',
        'amount',
        'currency',
        'status',
        'match_method',
        'notes',
        'created_by',
        'confirmed_by',
        'confirmed_at',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'confirmed_at' => 'datetime',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function bankTransaction(): BelongsTo
    {
        return $this->belongsTo(BankTransaction::class);
    }

    public function bankTransactionSplit(): BelongsTo
    {
        return $this->belongsTo(BankTransactionSplit::class);
    }

    public function ksefInvoice(): BelongsTo
    {
        return $this->belongsTo(KsefInvoice::class);
    }

    public function costEntry(): BelongsTo
    {
        return $this->belongsTo(CostEntry::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function confirmedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_CONFIRMED => 'Zatwierdzone',
            self::STATUS_REJECTED => 'Odrzucone',
            default => 'Propozycja',
        };
    }

    public function statusBadgeVariant(): string
    {
        return match ($this->status) {
            self::STATUS_CONFIRMED => 'success',
            self::STATUS_REJECTED => 'secondary',
            default => 'warning',
        };
    }

    public function matchMethodLabel(): string
    {
        return match ($this->match_method) {
            'manual' => 'Ręcznie',
            'suggestion' => 'Z propozycji',
            'auto' => 'Auto',
            'zz' => 'Kod ZZ',
            'zx' => 'Paczka ZX',
            'ksef' => 'Numer KSeF',
            default => $this->match_method ?: '—',
        };
    }
}
