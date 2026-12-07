<?php

namespace App\Models;

use App\Traits\HasComments;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Company extends Model
{
    use HasComments, HasFactory;

    protected $fillable = [
        'name',
        'nip',
        'regon',
        'krs',
        'address',
        'city',
        'postal_code',
        'country',
        'requires_ksef',
        'founded_at',
        'active_from',
        'active_until',
        'president_name',
        'email',
        'phone',
        'notes',
    ];

    protected $casts = [
        'founded_at' => 'date',
        'active_from' => 'date',
        'active_until' => 'date',
        'country' => \App\Enums\EuropeanCountry::class,
        'requires_ksef' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::creating(function (Company $company) {
            if ($company->active_from === null) {
                $company->active_from = $company->founded_at ?? now()->toDateString();
            }
            if ($company->requires_ksef === null) {
                $company->requires_ksef = $company->defaultRequiresKsef();
            }
        });
    }

    /**
     * Spółki spoza PL zwykle nie mają KSeF — Impek i domknięcie miesiąca je pomijają.
     */
    public function requiresKsef(): bool
    {
        return (bool) ($this->requires_ksef ?? $this->defaultRequiresKsef());
    }

    public function defaultRequiresKsef(): bool
    {
        $country = $this->country;

        return $country === null || $country === \App\Enums\EuropeanCountry::POLAND;
    }

    /**
     * Spółka jest w obiegu między active_from a active_until (puste do = nadal).
     */
    public function scopeActiveDuring(Builder $query, string $start, string $end): Builder
    {
        return $query
            ->where(function (Builder $q) use ($end) {
                $q->whereNull('active_from')->orWhereDate('active_from', '<=', $end);
            })
            ->where(function (Builder $q) use ($start) {
                $q->whereNull('active_until')->orWhereDate('active_until', '>=', $start);
            });
    }

    public function isActiveOn(CarbonInterface|string $date): bool
    {
        $day = $date instanceof CarbonInterface ? $date->toDateString() : $date;
        if ($this->active_from && $this->active_from->toDateString() > $day) {
            return false;
        }

        return $this->active_until === null || $this->active_until->toDateString() >= $day;
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(CompanyAssignment::class);
    }

    public function employeeDocuments(): HasMany
    {
        return $this->hasMany(EmployeeDocument::class);
    }

    public function ksefCredential(): HasOne
    {
        return $this->hasOne(KsefCredential::class);
    }

    public function ksefInvoices(): HasMany
    {
        return $this->hasMany(KsefInvoice::class);
    }

    public function ksefSyncRuns(): HasMany
    {
        return $this->hasMany(KsefSyncRun::class);
    }

    public function bankAccounts(): HasMany
    {
        return $this->hasMany(BankAccount::class);
    }

    public function bankTransactions(): HasMany
    {
        return $this->hasMany(BankTransaction::class);
    }

    public function bankStatementImports(): HasMany
    {
        return $this->hasMany(BankStatementImport::class);
    }

    public function employees(): BelongsToMany
    {
        return $this->belongsToMany(Employee::class, 'company_assignments')
            ->withPivot('start_date', 'end_date', 'notes')
            ->withTimestamps();
    }
}
