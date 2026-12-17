<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Organization extends Model
{
    protected $fillable = [
        'ceo_user_id',
    ];

    public function ceo(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ceo_user_id');
    }

    public static function current(): self
    {
        return static::query()->first() ?? static::query()->create([
            'ceo_user_id' => null,
        ]);
    }
}
