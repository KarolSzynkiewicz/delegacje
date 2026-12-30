<?php

namespace App\Models;

use App\Enums\OfficeLeaveRequestStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OfficeLeaveRequestEvent extends Model
{
    protected $fillable = [
        'office_leave_request_id',
        'from_status',
        'to_status',
        'actor_id',
        'note',
    ];

    protected $casts = [
        'from_status' => OfficeLeaveRequestStatus::class,
        'to_status' => OfficeLeaveRequestStatus::class,
    ];

    public function request(): BelongsTo
    {
        return $this->belongsTo(OfficeLeaveRequest::class, 'office_leave_request_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
