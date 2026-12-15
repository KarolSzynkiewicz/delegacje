<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BankStatementImport extends Model
{
    public const STATUS_IMPORTED = 'imported';

    public const STATUS_FAILED = 'failed';

    public const FORMAT_MT940 = 'mt940';

    public const FORMAT_BPN_CSV = 'bpn_csv';

    public const FORMAT_QONTO_CSV = 'qonto_csv';

    public const FORMAT_SG_CSV = 'sg_csv';

    public const FORMAT_CA_PDF = 'ca_pdf';

    public const FORMAT_QONTO_PDF = 'qonto_pdf';

    public const FORMAT_MBANK_PDF = 'mbank_pdf';

    public const FORMAT_BPN_PDF = 'bpn_pdf';

    public const FORMAT_SG_PDF = 'sg_pdf';

    public const FORMAT_WISE_PDF = 'wise_pdf';

    public const FORMAT_BNP_PDF = 'bnp_pdf';

    public const FORMAT_REVOLUT_PDF = 'revolut_pdf';

    protected $fillable = [
        'company_id',
        'bank_account_id',
        'format',
        'transaction_reference',
        'statement_number',
        'statement_sequence',
        'opening_balance_date',
        'opening_balance_dc',
        'opening_balance',
        'closing_balance_date',
        'closing_balance_dc',
        'closing_balance',
        'currency',
        'original_filename',
        'content_sha256',
        'storage_path',
        'transaction_count',
        'created_count',
        'duplicate_count',
        'status',
        'error',
        'imported_by',
        'imported_at',
    ];

    protected $casts = [
        'opening_balance_date' => 'date',
        'closing_balance_date' => 'date',
        'opening_balance' => 'decimal:2',
        'closing_balance' => 'decimal:2',
        'statement_sequence' => 'integer',
        'transaction_count' => 'integer',
        'created_count' => 'integer',
        'duplicate_count' => 'integer',
        'imported_at' => 'datetime',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(BankAccount::class);
    }

    public function importedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'imported_by');
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(BankTransaction::class);
    }

    /**
     * Etykieta w selektorze mapowania: okres, spółka, rachunek, plik.
     */
    public function formatLabel(): string
    {
        return match ($this->format) {
            self::FORMAT_MT940 => 'MT940',
            self::FORMAT_BPN_CSV => 'Banque Populaire CSV',
            self::FORMAT_QONTO_CSV => 'Qonto CSV',
            self::FORMAT_SG_CSV => 'Société Générale CSV',
            self::FORMAT_CA_PDF => 'Credit Agricole PDF',
            self::FORMAT_QONTO_PDF => 'Qonto PDF',
            self::FORMAT_MBANK_PDF => 'mBank PDF',
            self::FORMAT_BPN_PDF => 'Banque Populaire PDF',
            self::FORMAT_SG_PDF => 'Société Générale PDF',
            self::FORMAT_WISE_PDF => 'Wise PDF',
            self::FORMAT_BNP_PDF => 'BNP Paribas PDF',
            self::FORMAT_REVOLUT_PDF => 'Revolut PDF',
            default => (string) ($this->format ?: '—'),
        };
    }

    /**
     * Rodzaj pliku na liście operacji: MT940, PDF albo CSV.
     */
    public function fileKindLabel(): string
    {
        $format = (string) $this->format;

        return match (true) {
            $format === self::FORMAT_MT940 => 'MT940',
            str_ends_with($format, '_csv') => 'CSV',
            str_ends_with($format, '_pdf') => 'PDF',
            default => $format !== '' ? strtoupper($format) : '—',
        };
    }

    /**
     * Bank zaszyty w formacie importu. MT940 bierze bank z rachunku.
     */
    public function sourceBankName(): ?string
    {
        return match ($this->format) {
            self::FORMAT_BPN_CSV, self::FORMAT_BPN_PDF => 'Banque Populaire',
            self::FORMAT_QONTO_CSV, self::FORMAT_QONTO_PDF => 'Qonto',
            self::FORMAT_SG_CSV, self::FORMAT_SG_PDF => 'Société Générale',
            self::FORMAT_CA_PDF => 'Credit Agricole',
            self::FORMAT_MBANK_PDF => 'mBank',
            self::FORMAT_WISE_PDF => 'Wise',
            self::FORMAT_BNP_PDF => 'BNP Paribas',
            self::FORMAT_REVOLUT_PDF => 'Revolut',
            default => null,
        };
    }

    /**
     * Kod banku z formatu pliku. MT940 nie niesie banku — wtedy liczy się rachunek.
     */
    public function sourceBankCode(): ?string
    {
        return match ($this->format) {
            self::FORMAT_MBANK_PDF => 'mbank',
            self::FORMAT_QONTO_PDF, self::FORMAT_QONTO_CSV => 'qonto',
            self::FORMAT_SG_PDF, self::FORMAT_SG_CSV => 'sg',
            self::FORMAT_BPN_PDF, self::FORMAT_BPN_CSV => 'bpn',
            self::FORMAT_CA_PDF => 'ca',
            self::FORMAT_WISE_PDF => 'wise',
            self::FORMAT_BNP_PDF => 'paribas',
            self::FORMAT_REVOLUT_PDF => 'revolut',
            default => null,
        };
    }

    public function mappingLabel(): string
    {
        $from = $this->opening_balance_date?->format('Y-m-d');
        $to = $this->closing_balance_date?->format('Y-m-d');
        $span = $from && $to
            ? $from.' – '.$to
            : ($this->imported_at?->format('Y-m-d') ?? '');
        $file = $this->original_filename
            ?: ($this->statement_number ? 'Nr '.$this->statement_number : 'Wyciąg #'.$this->id);
        $ops = $this->transaction_count ? $this->transaction_count.' op.' : null;

        return collect([
            $span,
            $this->company?->name,
            $this->bankAccount?->name,
            $file,
            $ops,
        ])->filter(fn ($part) => $part !== null && $part !== '')->implode(' · ');
    }
}
