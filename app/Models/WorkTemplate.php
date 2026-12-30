<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A task in the master list. A new project gets a copy of it, so editing one never changes work that exists. */
class WorkTemplate extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['is_active' => 'boolean', 'due_days' => 'integer'];

    public function subgroup(): BelongsTo
    {
        return $this->belongsTo(WorkSubgroup::class, 'subgroup_id');
    }

    public function scopeActive(Builder $q): void
    {
        $q->where('is_active', true);
    }

    public function often(): string
    {
        return config("teams.frequencies.{$this->frequency}.label") ?? config("teams.one_off.{$this->frequency}", $this->frequency);
    }
}
