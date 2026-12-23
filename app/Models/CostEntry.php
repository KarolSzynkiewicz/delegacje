<?php

namespace App\Models;

use App\Models\Concerns\HasCostMpk;
use App\Support\CostTaxonomy;
use App\Support\PaymentReference;
use App\Support\StoredInvoice;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Wspólna pozycja kosztu (dawniej cienka otoczka rejestru).
 *
 * Trzyma kwotę, walutę, datę, kategorię taksonomii i opcjonalne „dotyczy”
 * (concernable). source_type/source_id to legacy link do starego CRUD-u
 * (dual-write) — docelowo zbędny po wyłączeniu osobnych tabel źródeł.
 */
class CostEntry extends Model
{
    use HasCostMpk;

    public const SOURCE_FIXED = 'fixed_cost_entry';

    public const SOURCE_PROJECT = 'project_variable_cost';

    public const SOURCE_TRANSPORT = 'transport_cost';

    public const SOURCE_REPAIR = 'vehicle_repair';

    public const SOURCE_PAYROLL = 'payroll';

    public const SOURCE_ADVANCE = 'advance';

    public const SOURCE_LEASE = 'accommodation_lease';

    public const MPK_PROJECT = 'project';

    public const MPK_DEPARTMENT = 'department';

    public const MPK_COMPANY = 'company';

    protected $fillable = [
        'source_type',
        'source_id',
        'company_id',
        'payment_code',
        'payment_batch_id',
        'name',
        'amount',
        'currency',
        'incurred_date',
        'category',
        'concernable_type',
        'concernable_id',
        'mpk_type',
        'mpk_id',
        'classification_manual',
        'period_year',
        'period_month',
        'financially_irrelevant',
        'comment',
        'invoice_path',
        'invoice_original_name',
    ];

    protected static function booted(): void
    {
        static::created(function (self $entry) {
            $entry->ensurePaymentCode();
        });
    }

    /**
     * Kod do tytułu przelewu bankowego (ZZ{id}).
     */
    public function ensurePaymentCode(): string
    {
        $expected = PaymentReference::codeFor((int) $this->id);
        if ($this->payment_code === $expected) {
            return $expected;
        }

        $this->forceFill(['payment_code' => $expected])->saveQuietly();

        return $expected;
    }

    public function paymentCode(): string
    {
        if (filled($this->payment_code)) {
            return (string) $this->payment_code;
        }

        return $this->id ? PaymentReference::codeFor((int) $this->id) : '';
    }

    protected $casts = [
        'amount' => 'decimal:2',
        'incurred_date' => 'date',
        'period_year' => 'integer',
        'period_month' => 'integer',
        'financially_irrelevant' => 'boolean',
        'classification_manual' => 'boolean',
        'mpk_id' => 'integer',
    ];

    /**
     * @return array<string, string> alias morph → etykieta pochodzenia (legacy UI)
     */
    public static function sourceTypeOptions(): array
    {
        return [
            self::SOURCE_FIXED => 'Ogólnofirmowy',
            self::SOURCE_PROJECT => 'Projektowy',
            self::SOURCE_TRANSPORT => 'Transport',
            self::SOURCE_REPAIR => 'Serwis',
            self::SOURCE_PAYROLL => 'Payroll',
            self::SOURCE_ADVANCE => 'Zaliczka',
            self::SOURCE_LEASE => 'Najem mieszkania',
        ];
    }

    /**
     * @return array<string, class-string<Model>>
     */
    public static function sourceModels(): array
    {
        return [
            self::SOURCE_FIXED => FixedCostEntry::class,
            self::SOURCE_PROJECT => ProjectVariableCost::class,
            self::SOURCE_TRANSPORT => TransportCost::class,
            self::SOURCE_REPAIR => VehicleRepair::class,
            self::SOURCE_PAYROLL => Payroll::class,
            self::SOURCE_ADVANCE => Advance::class,
            self::SOURCE_LEASE => AccommodationLease::class,
        ];
    }

    /**
     * @return array<int, string>
     */
    public static function monthOptions(): array
    {
        return [
            1 => 'Styczeń',
            2 => 'Luty',
            3 => 'Marzec',
            4 => 'Kwiecień',
            5 => 'Maj',
            6 => 'Czerwiec',
            7 => 'Lipiec',
            8 => 'Sierpień',
            9 => 'Wrzesień',
            10 => 'Październik',
            11 => 'Listopad',
            12 => 'Grudzień',
        ];
    }

    public const INVOICE_DISK = StoredInvoice::DISK;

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

    public function deleteInvoiceFile(): void
    {
        if ($this->invoice_path) {
            StoredInvoice::delete($this->invoice_path);
        }
    }

    public function source(): MorphTo
    {
        return $this->morphTo();
    }

    public function concernable(): MorphTo
    {
        return $this->morphTo();
    }

    public function concerns(): HasMany
    {
        return $this->hasMany(CostEntryConcern::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function paymentBatch(): BelongsTo
    {
        return $this->belongsTo(CostPaymentBatch::class, 'payment_batch_id');
    }

    public function costLinks(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(CostLink::class);
    }

    public function activeCostLinks(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->costLinks()->where('status', '!=', CostLink::STATUS_REJECTED);
    }

    public function getSourceTypeLabelAttribute(): string
    {
        if (! $this->source_type) {
            return 'Ręczny';
        }

        return self::sourceTypeOptions()[$this->source_type] ?? $this->source_type;
    }

    /**
     * @return array<string, string> morph alias → etykieta w pickerze „Dotyczy”
     */
    public static function concernableTypeOptions(): array
    {
        return [
            'project' => 'Projekt',
            'employee' => 'Pracownik',
            'vehicle' => 'Pojazd',
            'accommodation' => 'Mieszkanie',
            'logistics_event' => 'Wyjazd',
            'transport' => 'Bilet',
            'payroll' => 'Wypłata',
            'advance' => 'Zaliczka',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function mpkTypeOptions(): array
    {
        return [
            self::MPK_COMPANY => 'Cała firma',
            self::MPK_PROJECT => 'Projekt',
            self::MPK_DEPARTMENT => 'Dział',
        ];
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
            $target instanceof LogisticsEvent => $target->showUrl(),
            $target instanceof Transport => $target->logisticsEvent?->showUrl(),
            $target instanceof Payroll => route('payrolls.show', $target),
            $target instanceof Advance => route('advances.show', $target),
            default => null,
        };
    }

    public function concernableLabel(): ?string
    {
        return $this->sourceContext();
    }

    public function getCategoryLabelAttribute(): string
    {
        return CostTaxonomy::label($this->category);
    }

    public function getPeriodLabelAttribute(): string
    {
        $month = self::monthOptions()[$this->period_month] ?? $this->period_month;

        return "{$month} {$this->period_year}";
    }

    public function sourceBadgeVariant(): string
    {
        return match (CostTaxonomy::groupOf($this->category) ?? $this->source_type) {
            'transport' => 'accent',
            'fleet' => 'warning',
            'rent' => 'secondary',
            'project' => 'info',
            'labor' => 'success',
            'overhead' => 'secondary',
            self::SOURCE_FIXED => 'secondary',
            self::SOURCE_PROJECT => 'info',
            self::SOURCE_TRANSPORT => 'accent',
            self::SOURCE_REPAIR => 'warning',
            self::SOURCE_PAYROLL, self::SOURCE_ADVANCE => 'success',
            default => 'secondary',
        };
    }

    /**
     * Kwota z lokalnej kolumny; fallback do źródła (rekordy sprzed hydracji).
     */
    public function amount(): ?float
    {
        if (array_key_exists('amount', $this->attributes) && $this->attributes['amount'] !== null) {
            return (float) $this->attributes['amount'];
        }

        $source = $this->source;
        if (! $source) {
            return null;
        }

        if ($source instanceof VehicleRepair) {
            return $source->price === null ? null : (float) $source->price;
        }

        if ($source instanceof Payroll) {
            return $source->total_amount === null ? null : (float) $source->total_amount;
        }

        $value = $source->amount ?? null;

        return $value === null ? null : (float) $value;
    }

    public function currency(): ?string
    {
        if (array_key_exists('currency', $this->attributes) && filled($this->attributes['currency'])) {
            return strtoupper((string) $this->attributes['currency']);
        }

        $currency = $this->source?->currency;

        return $currency ? strtoupper((string) $currency) : null;
    }

    public function sourceDate(): ?CarbonInterface
    {
        if ($this->incurred_date) {
            return $this->incurred_date;
        }

        $source = $this->source;

        return match (true) {
            $source instanceof FixedCostEntry => $source->accounting_date ?? $source->period_start,
            $source instanceof ProjectVariableCost => $source->incurred_date ?? $source->created_at,
            $source instanceof TransportCost => $source->cost_date,
            $source instanceof VehicleRepair => $source->end_date ?? $source->start_date,
            $source instanceof Payroll => $source->period_end ?? $source->period_start,
            $source instanceof Advance => $source->date,
            $source instanceof AccommodationLease => $source->start_date,
            default => null,
        };
    }

    /**
     * @return list<array{label: string, url: ?string}>
     */
    public function concernItems(): array
    {
        $items = [];

        if ($this->relationLoaded('concerns') && $this->concerns->isNotEmpty()) {
            foreach ($this->concerns as $concern) {
                $label = $this->labelForConcern($concern->concernable);
                if ($label) {
                    $items[] = [
                        'type' => $concern->concernable_type,
                        'id' => (int) $concern->concernable_id,
                        'label' => $label,
                        'url' => $this->urlForConcern($concern->concernable),
                    ];
                }
            }

            return $items;
        }

        if ($this->concernable) {
            $label = $this->labelForConcern($this->concernable);
            if ($label) {
                $items[] = [
                    'type' => $this->concernable_type,
                    'id' => (int) $this->concernable_id,
                    'label' => $label,
                    'url' => $this->urlForConcern($this->concernable),
                ];
            }
        }

        return $items;
    }

    public function sourceContext(): ?string
    {
        $items = $this->concernItems();
        if ($items !== []) {
            return collect($items)->pluck('label')->implode(' · ');
        }

        $source = $this->source;

        return match (true) {
            $source instanceof FixedCostEntry => $source->category
                ? (FixedCostTemplate::categoryOptions()[$source->category] ?? $source->category)
                : $source->template?->name,
            $source instanceof ProjectVariableCost => $source->project?->name,
            $source instanceof TransportCost => TransportCost::costTypeLabels()[$source->cost_type] ?? $source->cost_type,
            $source instanceof VehicleRepair => trim(($source->vehicle?->registration_number ?? '').' · '.$source->action_type?->label(), ' ·'),
            $source instanceof Payroll, $source instanceof Advance => $source->employee?->full_name,
            $source instanceof AccommodationLease => $source->accommodation?->name,
            default => null,
        };
    }

    private function labelForConcern(?Model $target): ?string
    {
        if (! $target) {
            return null;
        }

        return match (true) {
            $target instanceof Project => $target->name,
            $target instanceof Vehicle => $target->registration_number,
            $target instanceof Employee => $target->full_name,
            $target instanceof Accommodation => $target->name ?? ('Mieszkanie #'.$target->id),
            $target instanceof LogisticsEvent => $target->concernableLabel(),
            $target instanceof Transport => $target->concernableLabel(),
            $target instanceof Payroll => 'Wypłata #'.$target->id,
            $target instanceof Advance => 'Zaliczka #'.$target->id,
            default => class_basename($target).' #'.$target->getKey(),
        };
    }

    private function urlForConcern(?Model $target): ?string
    {
        if (! $target) {
            return null;
        }

        return match (true) {
            $target instanceof Project => route('projects.show', $target),
            $target instanceof Vehicle => route('vehicles.show', $target),
            $target instanceof Employee => route('employees.show', $target),
            $target instanceof Accommodation => route('accommodations.show', $target),
            $target instanceof LogisticsEvent => $target->showUrl(),
            $target instanceof Transport => $target->logisticsEvent?->showUrl(),
            $target instanceof Payroll => route('payrolls.show', $target),
            $target instanceof Advance => route('advances.show', $target),
            default => null,
        };
    }

    public function sourceUrl(): ?string
    {
        if (! $this->source_id) {
            return null;
        }

        return match ($this->source_type) {
            self::SOURCE_FIXED => route('fixed-cost-entries.show', $this->source_id),
            self::SOURCE_PROJECT => route('project-variable-costs.show', $this->source_id),
            self::SOURCE_TRANSPORT => route('transport-costs.show', $this->source_id),
            self::SOURCE_REPAIR => route('vehicle-repairs.show', $this->source_id),
            self::SOURCE_PAYROLL => route('payrolls.show', $this->source_id),
            self::SOURCE_ADVANCE => route('advances.show', $this->source_id),
            self::SOURCE_LEASE => $this->source instanceof AccommodationLease && $this->source->accommodation_id
                ? route('accommodations.show', $this->source->accommodation_id)
                : null,
            default => null,
        };
    }

    /**
     * Podgląd kosztu: legacy CRUD źródła, inaczej karta w rejestrze.
     */
    public function detailUrl(): string
    {
        return $this->sourceUrl() ?: route('cost-registry.show', $this);
    }
}
