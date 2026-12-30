<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Short news from the team to a client. */
class ClientUpdate extends Model
{
    protected $guarded = ['id'];

    /** News about one project follows the project. */
    public function scopeVisibleTo(Builder $q, User $user): void
    {
        $q->where(fn ($w) => $w->whereNull('client_updates.project_id')->orWhereHas('project', fn ($p) => $p->visibleTo($user)));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}
