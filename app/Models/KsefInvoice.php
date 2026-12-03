<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Faktura pobrana z KSeF — rekord źródłowy, po imporcie niezmienny.
 *
 * Tożsamość: spółka + środowisko + rola spółki na fakturze + numer KSeF.
 * Rola jest w kluczu, bo faktura między dwiema naszymi spółkami legalnie
 * występuje dwa razy: u sprzedawcy i u nabywcy.
 */
class KsefInvoice extends Model
{
    public const ROLE_BUYER = 'buyer';

    public const ROLE_SELLER = 'seller';

    public const XML_PENDING = 'pending';

    public const XML_FETCHED = 'fetched';

    public const XML_FAILED = 'failed';

    protected $fillable = [
        'company_id',
        'environment',
        'subject_role',
        'ksef_number',
        'invoice_number',
        'invoice_type',
        'form_code',
        'issue_date',
        'invoicing_date',
        'acquisition_date',
        'permanent_storage_date',
        'seller_nip',
        'seller_name',
        'buyer_identifier_type',
        'buyer_identifier',
        'buyer_name',
        'net_amount',
        'gross_amount',
        'vat_amount_pln',
        'currency',
        'invoicing_mode',
        'is_self_invoicing',
        'has_attachment',
        'invoice_hash',
        'corrected_invoice_hash',
        'metadata',
        'xml_status',
        'xml_attempts',
        'xml_error',
        'xml_fetched_at',
        'ksef_sync_run_id',
    ];

    protected $casts = [
        'issue_date' => 'date',
        'invoicing_date' => 'datetime',
        'acquisition_date' => 'datetime',
        'permanent_storage_date' => 'datetime',
        'net_amount' => 'decimal:2',
        'gross_amount' => 'decimal:2',
        'vat_amount_pln' => 'decimal:2',
        'is_self_invoicing' => 'boolean',
        'has_attachment' => 'boolean',
        'metadata' => 'array',
        'xml_attempts' => 'integer',
        'xml_fetched_at' => 'datetime',
    ];

    /**
     * @return array<string, string>
     */
    public static function invoiceTypeLabels(): array
    {
        return [
            'Vat' => 'Podstawowa',
            'Zal' => 'Zaliczkowa',
            'Kor' => 'Korygująca',
            'Roz' => 'Rozliczeniowa',
            'Upr' => 'Uproszczona',
            'KorZal' => 'Korekta zaliczkowej',
            'KorRoz' => 'Korekta rozliczeniowej',
            'VatPef' => 'PEF podstawowa',
            'VatPefSp' => 'PEF specjalizowana',
            'KorPef' => 'PEF korygująca',
            'VatRr' => 'VAT RR',
            'KorVatRr' => 'Korekta VAT RR',
        ];
    }

    /**
     * Pola z odpowiedzi POST /invoices/query/metadata zapisane w kolumnach.
     * Całą odpowiedź trzymamy dodatkowo w `metadata`.
     *
     * @param  array<string, mixed>  $metadata
     * @return array<string, mixed>
     */
    public static function attributesFromMetadata(array $metadata): array
    {
        $timezone = config('app.timezone');
        $dateTime = fn (?string $value) => $value ? CarbonImmutable::parse($value)->setTimezone($timezone) : null;

        return [
            'ksef_number' => (string) $metadata['ksefNumber'],
            'invoice_number' => mb_substr((string) ($metadata['invoiceNumber'] ?? ''), 0, 256),
            'invoice_type' => (string) ($metadata['invoiceType'] ?? 'Vat'),
            'form_code' => isset($metadata['formCode']['systemCode']) ? (string) $metadata['formCode']['systemCode'] : null,
            'issue_date' => (string) $metadata['issueDate'],
            'invoicing_date' => $dateTime($metadata['invoicingDate'] ?? null),
            'acquisition_date' => $dateTime($metadata['acquisitionDate'] ?? null),
            'permanent_storage_date' => $dateTime($metadata['permanentStorageDate'] ?? null),
            'seller_nip' => (string) ($metadata['seller']['nip'] ?? ''),
            'seller_name' => isset($metadata['seller']['name']) ? mb_substr((string) $metadata['seller']['name'], 0, 512) : null,
            'buyer_identifier_type' => $metadata['buyer']['identifier']['type'] ?? null,
            'buyer_identifier' => $metadata['buyer']['identifier']['value'] ?? null,
            'buyer_name' => isset($metadata['buyer']['name']) ? mb_substr((string) $metadata['buyer']['name'], 0, 512) : null,
            'net_amount' => (float) ($metadata['netAmount'] ?? 0),
            'gross_amount' => (float) ($metadata['grossAmount'] ?? 0),
            'vat_amount_pln' => (float) ($metadata['vatAmount'] ?? 0),
            'currency' => strtoupper((string) ($metadata['currency'] ?? 'PLN')),
            'invoicing_mode' => $metadata['invoicingMode'] ?? null,
            'is_self_invoicing' => (bool) ($metadata['isSelfInvoicing'] ?? false),
            'has_attachment' => (bool) ($metadata['hasAttachment'] ?? false),
            'invoice_hash' => (string) ($metadata['invoiceHash'] ?? ''),
            'corrected_invoice_hash' => $metadata['hashOfCorrectedInvoice'] ?? null,
            'metadata' => $metadata,
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function syncRun(): BelongsTo
    {
        return $this->belongsTo(KsefSyncRun::class, 'ksef_sync_run_id');
    }

    public function xml(): HasOne
    {
        return $this->hasOne(KsefInvoiceXml::class, 'ksef_invoice_id');
    }

    public function costLinks(): HasMany
    {
        return $this->hasMany(CostLink::class);
    }

    public function invoiceTypeLabel(): string
    {
        return self::invoiceTypeLabels()[$this->invoice_type] ?? $this->invoice_type;
    }

    public function isCorrection(): bool
    {
        return str_starts_with($this->invoice_type, 'Kor');
    }

    public function counterpartyNip(): ?string
    {
        return $this->subject_role === self::ROLE_BUYER ? $this->seller_nip : $this->buyer_identifier;
    }

    public function counterpartyName(): ?string
    {
        return $this->subject_role === self::ROLE_BUYER ? $this->seller_name : $this->buyer_name;
    }

    /**
     * Faktury, w których kontrahent występuje jako sprzedawca albo nabywca (NIP).
     */
    public function scopeForCounterpartyNip(Builder $query, string $nip): Builder
    {
        $nip = preg_replace('/\D/', '', $nip);

        return $query->where(function (Builder $inner) use ($nip) {
            $inner->where('seller_nip', $nip)
                ->orWhere(function (Builder $buyer) use ($nip) {
                    $buyer->whereRaw('LOWER(buyer_identifier_type) = ?', ['nip'])
                        ->where('buyer_identifier', $nip);
                });
        });
    }

    public function xmlStatusLabel(): string
    {
        return match ($this->xml_status) {
            self::XML_FETCHED => 'Pobrany',
            self::XML_FAILED => 'Błąd',
            default => 'Niepobrany',
        };
    }

    public function xmlStatusBadgeVariant(): string
    {
        return match ($this->xml_status) {
            self::XML_FETCHED => 'success',
            self::XML_FAILED => 'danger',
            default => 'secondary',
        };
    }
}
