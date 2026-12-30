<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A group in the master list, such as SEO. Projects and tasks keep its slug in their `service` column. */
class WorkGroup extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['is_active' => 'boolean'];

    protected static function booted(): void
    {
        static::saved(fn () => app()->forgetInstance('work.groups'));
    }

    public function subgroups(): HasMany
    {
        return $this->hasMany(WorkSubgroup::class, 'group_id')->orderBy('position');
    }

    public function scopeActive(Builder $q): void
    {
        $q->where('is_active', true);
    }

    /** slug => name of every group, hidden ones too: older projects still use them. Read once per request. */
    public static function names(): array
    {
        if (! app()->bound('work.groups')) {
            app()->instance('work.groups', (object) ['names' => self::orderBy('position')->pluck('name', 'slug')->all()]);
        }

        return app('work.groups')->names;
    }

    public static function label(?string $slug): string
    {
        return self::names()[$slug] ?? (string) $slug;
    }
}
