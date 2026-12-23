<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class BankTransactionConcern extends Model
{
    protected $fillable = [
        'bank_transaction_id',
        'bank_transaction_split_id',
        'scope_split_id',
        'concernable_type',
        'concernable_id',
    ];

    protected $casts = [
        'bank_transaction_id' => 'integer',
        'bank_transaction_split_id' => 'integer',
        'scope_split_id' => 'integer',
        'concernable_id' => 'integer',
    ];

    public function bankTransaction(): BelongsTo
    {
        return $this->belongsTo(BankTransaction::class);
    }

    public function split(): BelongsTo
    {
        return $this->belongsTo(BankTransactionSplit::class, 'bank_transaction_split_id');
    }

    public function concernable(): MorphTo
    {
        return $this->morphTo();
    }
}
