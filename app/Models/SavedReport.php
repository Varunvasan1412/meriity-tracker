<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A client report, kept as it was when it was shared. */
class SavedReport extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['data' => 'array', 'from' => 'date:Y-m-d', 'to' => 'date:Y-m-d'];

    /** One project's report follows the project. One on all of a client's work is for whoever can open all of it, or shared it. */
    public function scopeVisibleTo(Builder $q, User $user): void
    {
        $q->whereHas('organization', fn ($o) => $o->visibleTo($user));
        if (! $user->allows('all_projects')) {
            $all = Organization::whereDoesntHave('projects', fn ($p) => $p->whereNotIn('projects.id', Project::visibleTo($user)->select('projects.id')));
            $q->where(fn ($w) => $w->where('saved_reports.user_id', $user->id)
                ->orWhereIn('saved_reports.project_id', Project::visibleTo($user)->select('projects.id'))
                ->orWhere(fn ($n) => $n->whereNull('saved_reports.project_id')->whereIn('saved_reports.organization_id', $all->select('organizations.id'))));
        }
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
