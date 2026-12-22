<?php

namespace App\Models\Concerns;

use App\Models\CostEntry;
use App\Models\Department;
use App\Models\Project;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

trait HasCostMpk
{
    public function mpkProject(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'mpk_id');
    }

    public function mpkLabel(): ?string
    {
        if ($this->mpk_type === CostEntry::MPK_PROJECT && $this->mpk_id) {
            return $this->mpkProject?->name ?? 'Projekt #'.$this->mpk_id;
        }

        if ($this->mpk_type === CostEntry::MPK_COMPANY) {
            return 'Cała firma';
        }

        if ($this->mpk_type === CostEntry::MPK_DEPARTMENT && $this->mpk_id) {
            return Department::query()->whereKey($this->mpk_id)->value('name') ?: 'Dział #'.$this->mpk_id;
        }

        return null;
    }
}
