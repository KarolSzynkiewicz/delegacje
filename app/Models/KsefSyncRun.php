<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Jedno pobranie faktur z KSeF za okres — ślad, kto i kiedy pobierał, z jakim wynikiem.
 */
class KsefSyncRun extends Model
{
    public const STATUS_RUNNING = 'running';

    public const STATUS_SUCCESS = 'success';

    public const STATUS_FAILED = 'failed';

    public const DATE_ISSUE = 'Issue';

    public const DATE_PERMANENT_STORAGE = 'PermanentStorage';

    protected $fillable = [
        'company_id',
        'environment',
        'subject_role',
        'date_type',
        'date_from',
        'date_to',
        'status',
        'found_count',
        'created_count',
        'existing_count',
        'error',
        'triggered_by',
        'started_at',
        'finished_at',
    ];

    protected $casts = [
        'date_from' => 'date',
        'date_to' => 'date',
        'found_count' => 'integer',
        'created_count' => 'integer',
        'existing_count' => 'integer',
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
    ];

    /**
     * @return array<string, string>
     */
    public static function dateTypeOptions(): array
    {
        return [
            self::DATE_ISSUE => 'Data wystawienia',
            self::DATE_PERMANENT_STORAGE => 'Data zapisu w KSeF',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function triggeredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'triggered_by');
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(KsefInvoice::class);
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_SUCCESS => 'Zakończone',
            self::STATUS_FAILED => 'Błąd',
            default => 'W toku',
        };
    }

    public function statusBadgeVariant(): string
    {
        return match ($this->status) {
            self::STATUS_SUCCESS => 'success',
            self::STATUS_FAILED => 'danger',
            default => 'info',
        };
    }
}
