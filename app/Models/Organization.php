<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A client company. */
class Organization extends Model
{
    protected $fillable = ['name', 'contact_name', 'contact_email', 'contact_phone', 'website', 'notes', 'is_active', 'is_key'];

    protected $casts = ['is_active' => 'boolean', 'is_key' => 'boolean'];

    public function projects(): HasMany
    {
        return $this->hasMany(Project::class);
    }

    public function issues(): HasMany
    {
        return $this->hasMany(Issue::class);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /** Managers see every client; everyone else sees the clients of projects they can open. */
    public function scopeVisibleTo(Builder $q, User $user): void
    {
        if ($user->isClient()) {
            $q->whereKey($user->organization_id ?? 0);
        } elseif (! $user->allows('manage')) {
            $q->whereHas('projects', fn ($p) => $p->visibleTo($user));
        }
    }
}
