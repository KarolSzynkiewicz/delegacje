<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CostCategoryMpkRule extends Model
{
    public const TARGET_DEPARTMENT = 'department';

    public const TARGET_COMPANY = 'company';

    protected $fillable = [
        'category',
        'target',
        'department_id',
    ];

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }
}
