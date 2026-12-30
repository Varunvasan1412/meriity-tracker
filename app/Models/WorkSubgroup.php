<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Part of a group, such as On-page SEO. */
class WorkSubgroup extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['is_active' => 'boolean'];

    public function group(): BelongsTo
    {
        return $this->belongsTo(WorkGroup::class, 'group_id');
    }

    public function templates(): HasMany
    {
        return $this->hasMany(WorkTemplate::class, 'subgroup_id')->orderBy('position');
    }

    public function scopeActive(Builder $q): void
    {
        $q->where('is_active', true);
    }
}
