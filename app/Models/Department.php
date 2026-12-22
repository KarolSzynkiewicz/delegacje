<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Department extends Model
{
    /**
     * Szare propozycje, dopóki organizacja nie ma własnego działu.
     *
     * @var list<array{slug: string, name: string}>
     */
    public const PRESETS = [
        ['slug' => 'handlowy', 'name' => 'Handlowy'],
        ['slug' => 'logistyka', 'name' => 'Logistyka'],
        ['slug' => 'rekrutacja', 'name' => 'Rekrutacja'],
    ];

    protected $fillable = [
        'name',
        'slug',
        'parent_id',
        'head_user_id',
        'sort_order',
    ];

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('sort_order')->orderBy('name');
    }

    public function head(): BelongsTo
    {
        return $this->belongsTo(User::class, 'head_user_id');
    }

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'department_user')->withTimestamps();
    }

    public function costMpkRules(): HasMany
    {
        return $this->hasMany(CostCategoryMpkRule::class);
    }

    /**
     * @return list<string>
     */
    public static function presetSlugs(): array
    {
        return array_column(self::PRESETS, 'slug');
    }
}
