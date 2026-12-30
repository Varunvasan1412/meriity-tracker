<?php

namespace App\Models;

use App\Support\Alerts;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;

/** One thing that happened to a task, a request or a project. Never edited or deleted. */
class WorkEvent extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected $casts = ['meta' => 'array', 'created_at' => 'datetime'];

    protected static function booted(): void
    {
        static::created(fn (self $e) => DB::afterCommit(fn () => Alerts::fromEvent($e)));
        static::updating(fn () => throw new LogicException('History cannot be changed.'));
        static::deleting(fn () => throw new LogicException('History cannot be deleted.'));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class)->withTrashed();
    }

    public function issue(): BelongsTo
    {
        return $this->belongsTo(Issue::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** Staff see events for projects they can open, plus issues they can open. */
    public function scopeVisibleTo(Builder $q, User $user): void
    {
        if ($user->isClient()) {
            $q->whereRaw('1 = 0'); // internal history; the portal will get its own view

            return;
        }
        if (! $user->allows('all_projects')) {
            $q->where(fn ($w) => $w->whereHas('project', fn ($p) => $p->visibleTo($user))
                ->orWhereHas('issue', fn ($i) => $i->visibleTo($user)));
        }
    }

    public static function record(Task|Issue $subject, ?User $by, string $type, mixed $old = null, mixed $new = null, ?string $note = null, array $meta = []): self
    {
        $cut = fn ($v) => $v === null || $v === '' ? null : Str::limit((string) $v, 290);

        return self::create([
            'project_id' => $subject->project_id,
            'task_id' => $subject instanceof Task ? $subject->id : null,
            'issue_id' => $subject instanceof Issue ? $subject->id : null,
            'user_id' => $by?->id,
            'type' => $type,
            'old_value' => $cut($old),
            'new_value' => $cut($new),
            'note' => $note ? Str::limit($note, 490) : null,
            'meta' => $meta ?: null,
        ]);
    }

    /** Something about the project as a whole: its phase or its checklist. */
    public static function onProject(Project $project, User $by, string $type, ?string $old, ?string $new, ?string $note = null, array $meta = []): self
    {
        return self::create(['project_id' => $project->id, 'user_id' => $by->id, 'type' => $type, 'old_value' => $old, 'new_value' => $new, 'note' => $note ? Str::limit($note, 490) : null, 'meta' => $meta ?: null]);
    }

    /** The event as a sentence after the person's name: "moved this from Ready to In progress". */
    public function sentence(): string
    {
        $label = fn ($v) => match (true) {
            $v === null => 'none',
            $this->type === 'status' => config(($this->issue_id ? 'teams.issue_statuses.' : 'teams.task_statuses.').$v, $v),
            in_array($this->type, ['priority', 'severity'], true) => config('teams.priorities.'.$v, $v),
            in_array($this->type, ['due_date', 'start_date'], true) => date('j M Y', strtotime($v)),
            $this->type === 'category' => config('teams.categories.'.$v, $v),
            $this->type === 'service' => WorkGroup::label($v),
            in_array($this->type, ['phase', 'project_state'], true) => config('teams.project_statuses.'.$v, $v),
            $this->type === 'type' => config('teams.issue_types.'.$v, $v),
            default => $v,
        };
        $old = $label($this->old_value);
        $new = $label($this->new_value);
        $change = fn (string $what) => match (true) {
            $this->old_value === null => "set the $what to $new",
            $this->new_value === null => "cleared the $what (it was $old)",
            default => "changed the $what from $old to $new",
        };

        return match ($this->type) {
            'created' => $this->issue_id ? 'logged this request' : ($this->user_id ? 'created this task' : 'created this from recurring work'),
            'status' => "moved this from $old to $new",
            'assignee' => match (true) {
                $this->old_value === null => "assigned this to $new",
                $this->new_value === null => "unassigned this (it was $old)",
                default => "reassigned this from $old to $new",
            },
            'owner' => $change('request owner'),
            'reviewer' => $change('reviewer'),
            'priority' => $change('priority'),
            'severity' => $change('severity'),
            'due_date' => $change('due date'),
            'start_date' => $change('start date'),
            'title' => $change('title'),
            'category' => $change('category'),
            'service' => $change('group'),
            'type' => $change('type'),
            'estimate' => $change('estimate in hours'),
            'actual' => $change('time spent in hours'),
            'project' => $change('project'),
            'description' => 'updated the description',
            'evidence' => 'updated the completion evidence',
            'details' => 'updated the details',
            'collaborators' => $change('collaborators'),
            'dependencies' => $change('dependencies'),
            'client_visible' => $this->new_value === 'yes' ? 'marked this client-visible' : 'marked this internal only',
            'reordered' => 'changed its order on the board',
            'comment' => $this->new_value === 'internal' ? 'added an internal note' : 'added a client-visible comment',
            'attachment' => "attached $new",
            'attachment_removed' => "removed the file $old",
            'converted' => "turned this into task $new",
            'from_issue' => "created this from request $new",
            'deleted' => 'deleted this task',
            'approval_requested' => "asked the client to approve $new",
            'approval_decided' => 'answered the approval request: '.config("teams.approval_statuses.{$this->new_value}", $new),
            'approval_withdrawn' => "withdrew the approval request $old",
            'phase' => "moved the project from $old to $new",
            'project_state' => match (true) {
                $this->new_value === 'on_hold' => 'put the project on hold',
                $this->new_value === 'archived' => 'archived the project',
                $this->old_value === 'archived' => 'brought the project back from the archive',
                default => 'started the project again',
            },
            'check' => "ticked \"$new\" in the ".config("teams.project_phases.{$this->meta['phase']}").' checklist',
            'uncheck' => "unticked \"$new\" in the ".config("teams.project_phases.{$this->meta['phase']}").' checklist',
            'checklist' => "changed the project's checklists",
            default => $this->type,
        };
    }
}
