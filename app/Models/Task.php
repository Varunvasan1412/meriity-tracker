<?php

namespace App\Models;

use App\Support\Dates;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Changes go through App\Support\TaskService, which records them in work_events. */
class Task extends Model
{
    use SoftDeletes;

    protected $guarded = ['id'];

    protected $casts = [
        'priority' => 'integer', 'position' => 'integer', 'client_visible' => 'boolean',
        'start_date' => 'date:Y-m-d', 'due_date' => 'date:Y-m-d',
        'focus_on' => 'date:Y-m-d', 'recurring_on' => 'date:Y-m-d', 'focus_rank' => 'integer',
        'assigned_at' => 'datetime', 'completed_at' => 'datetime',
    ];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function issue(): BelongsTo
    {
        return $this->belongsTo(Issue::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function collaborators(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'task_collaborators')->orderBy('name');
    }

    public function dependencies(): BelongsToMany
    {
        return $this->belongsToMany(Task::class, 'task_dependencies', 'task_id', 'depends_on_id');
    }

    public function dependents(): BelongsToMany
    {
        return $this->belongsToMany(Task::class, 'task_dependencies', 'depends_on_id', 'task_id');
    }

    public function approvals(): HasMany
    {
        return $this->hasMany(Approval::class)->orderByDesc('id');
    }

    public function comments(): MorphMany
    {
        return $this->morphMany(Comment::class, 'subject')->orderBy('id');
    }

    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'subject')->orderBy('id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(WorkEvent::class)->orderByDesc('id');
    }

    public function ref(): string
    {
        return sprintf('MER-%05d', $this->id);
    }

    public function isOpen(): bool
    {
        return $this->status !== 'completed';
    }

    public function isOverdue(): bool
    {
        return $this->isOpen() && $this->due_date && $this->due_date->format('Y-m-d') < Dates::today();
    }

    /** Clients only ever see tasks marked client-visible, in their own company's projects. */
    public function scopeVisibleTo(Builder $q, User $user): void
    {
        $q->whereHas('project', fn ($p) => $p->visibleTo($user));
        if ($user->isClient()) {
            $q->where('tasks.client_visible', true);
        }
    }

    public function scopeOpen(Builder $q): void
    {
        $q->where('tasks.status', '<>', 'completed');
    }

    /** The client has to do something: approve it, or send what it is blocked on. */
    public function scopeWaitingForClient(Builder $q): void
    {
        $q->where(fn ($w) => $w->where('tasks.status', 'client_review')->orWhere(fn ($b) => $b->where('tasks.status', 'blocked')->where('tasks.blocked_reason', 'client')));
    }

    /** Tasks in projects that are still running (archived and finished projects drop out of the daily views). */
    public function scopeLive(Builder $q): void
    {
        $q->whereHas('project', fn ($p) => $p->open());
    }

    /** Nobody is working on it: no assignee, or one whose account was switched off. */
    public function scopeUnowned(Builder $q): void
    {
        $q->where(fn ($w) => $w->whereNull('tasks.assignee_id')->orWhereHas('assignee', fn ($u) => $u->where('is_active', false)));
    }

    public function isUnowned(): bool
    {
        return ! $this->assignee || ! $this->assignee->is_active;
    }

    /** Tasks for one service, or all of them when none is given. */
    public function scopeInService(Builder $q, ?string $service): void
    {
        $q->when($service, fn ($w) => $w->where('tasks.service', $service));
    }

    /** Edit every field, reassign, reorder, delete. Employees may do this only for tasks they made for themselves. */
    public function canManage(User $user): bool
    {
        return $user->allows('assign') || $this->isOwnTask($user);
    }

    public function isOwnTask(User $user): bool
    {
        return ! $user->isClient() && $this->created_by === $user->id && $this->assignee_id === $user->id;
    }

    /** Move it along: status, time spent, evidence. */
    public function canWork(User $user): bool
    {
        return $this->canManage($user)
            || in_array($user->id, [$this->assignee_id, $this->reviewer_id], true)
            || $this->collaborators->contains('id', $user->id);
    }
}
