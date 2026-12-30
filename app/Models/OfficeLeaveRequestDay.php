<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OfficeLeaveRequestDay extends Model
{
    protected $fillable = [
        'office_leave_request_id',
        'work_date',
        'consumes_balance',
    ];

    protected $casts = [
        'work_date' => 'date',
        'consumes_balance' => 'boolean',
    ];

    public function request(): BelongsTo
    {
        return $this->belongsTo(OfficeLeaveRequest::class, 'office_leave_request_id');
    }
}
