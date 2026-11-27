<?php

namespace App\Models;

use App\Traits\HasComments;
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
        'founded_at',
        'president_name',
        'email',
        'phone',
        'notes',
    ];

    protected $casts = [
        'founded_at' => 'date',
        'country' => \App\Enums\EuropeanCountry::class,
    ];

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
