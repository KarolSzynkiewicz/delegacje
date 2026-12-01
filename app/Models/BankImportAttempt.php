<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BankImportAttempt extends Model
{
    public const IMPORTED = 'imported';

    public const NO_NEW = 'no_new';

    public const EMPTY = 'empty';

    protected $fillable = [
        'company_id',
        'bank_account_id',
        'period_year',
        'period_month',
        'outcome',
        'bank_statement_import_id',
        'user_id',
        'attempted_at',
    ];

    protected $casts = [
        'period_year' => 'integer',
        'period_month' => 'integer',
        'attempted_at' => 'datetime',
    ];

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

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function outcomeLabel(): string
    {
        return match ($this->outcome) {
            self::IMPORTED => 'Zaimportowano',
            self::NO_NEW => 'Próba, bez nowych operacji',
            self::EMPTY => 'Sprawdzone, brak operacji',
            default => $this->outcome,
        };
    }
}
