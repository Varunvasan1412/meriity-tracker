<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A line in the master checklists. No group: every project that has a client. No type: both types. */
class PhaseItem extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['is_active' => 'boolean'];

    public function group(): BelongsTo
    {
        return $this->belongsTo(WorkGroup::class, 'group_id');
    }

    public function scopeActive(Builder $q): void
    {
        $q->where('is_active', true);
    }
}
