<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class CostEntryConcern extends Model
{
    protected $fillable = [
        'cost_entry_id',
        'concernable_type',
        'concernable_id',
    ];

    public function costEntry(): BelongsTo
    {
        return $this->belongsTo(CostEntry::class);
    }

    public function concernable(): MorphTo
    {
        return $this->morphTo();
    }
}
