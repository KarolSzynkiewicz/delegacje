<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OfficeLeaveOccupancy extends Model
{
    protected $fillable = [
        'office_profile_id',
        'work_date',
        'office_leave_request_id',
    ];

    protected $casts = [
        'work_date' => 'date',
    ];

    public function profile(): BelongsTo
    {
        return $this->belongsTo(OfficeProfile::class, 'office_profile_id');
    }

    public function request(): BelongsTo
    {
        return $this->belongsTo(OfficeLeaveRequest::class, 'office_leave_request_id');
    }
}
