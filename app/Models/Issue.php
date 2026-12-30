<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Facades\DB;

/** Something a client asked for or reported. Kept apart from tasks; triage decides whether it becomes one. */
class Issue extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['severity' => 'integer', 'acknowledged_at' => 'datetime', 'resolved_at' => 'datetime'];

    public const CLOSED = ['resolved', 'declined'];

    public const UNDECIDED = ['new', 'triage'];

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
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
        return sprintf('MER-ISS-%05d', $this->id);
    }

    public function isOpen(): bool
    {
        return ! in_array($this->status, self::CLOSED, true);
    }

    public function scopeOpen(Builder $q): void
    {
        $q->whereNotIn('issues.status', self::CLOSED);
    }

    /** Waiting for a lead or manager to accept it, decline it or ask for more. */
    public function scopeUndecided(Builder $q): void
    {
        $q->whereIn('issues.status', self::UNDECIDED);
    }

    /** Decided, but no one looks after it: no owner, or one whose account was switched off. */
    public function scopeUnowned(Builder $q): void
    {
        $q->whereNotIn('issues.status', self::UNDECIDED)
            ->where(fn ($w) => $w->whereNull('issues.owner_id')->orWhereHas('owner', fn ($u) => $u->where('is_active', false)));
    }

    /** Someone else logged it or changed it since this person last opened it. Their own changes don't count. */
    public function scopeUnseenBy(Builder $q, User $user): void
    {
        $seen = fn ($s) => $s->from('issue_seen')->whereColumn('issue_seen.issue_id', 'issues.id')->where('issue_seen.user_id', $user->id);
        $q->where(fn ($w) => $w
            ->where(fn ($n) => $n->where(fn ($c) => $c->whereNull('issues.created_by')->orWhere('issues.created_by', '<>', $user->id))->whereNotExists($seen))
            ->orWhereExists(fn ($e) => $e->from('work_events')->whereColumn('work_events.issue_id', 'issues.id')
                ->where(fn ($c) => $c->whereNull('work_events.user_id')->orWhere('work_events.user_id', '<>', $user->id))
                ->whereNotExists(fn ($s) => $seen($s)->whereColumn('issue_seen.event_id', '>=', 'work_events.id'))));
    }

    /** Still open although every task made from it is completed: someone should check the work and resolve it. */
    public function scopeWorkDone(Builder $q): void
    {
        $q->open()->whereHas('tasks')->whereDoesntHave('tasks', fn ($t) => $t->where('status', '<>', 'completed'));
    }

    /**
     * The number beside Requests in the menu, always something this person can clear: decisions to make for those who
     * decide, and requests they haven't opened yet for everyone else. Returns the number and what it counts.
     */
    public static function badge(User $user): array
    {
        $q = self::visibleTo($user)->open();

        return $user->allows('assign') ? [$q->undecided()->count(), 'waiting for a decision'] : [$q->unseenBy($user)->count(), 'new or changed'];
    }

    /** @param iterable<int> $ids */
    public static function markSeen(User $user, iterable $ids): void
    {
        $rows = [];
        $last = DB::table('work_events')->whereIn('issue_id', $ids)->groupBy('issue_id')->selectRaw('issue_id, max(id) as last')->pluck('last', 'issue_id');
        foreach ($ids as $id) {
            $rows[] = ['user_id' => $user->id, 'issue_id' => $id, 'event_id' => $last[$id] ?? 0];
        }
        DB::table('issue_seen')->upsert($rows, ['user_id', 'issue_id'], ['event_id']);
    }

    /** Follows the project. Issues with no project yet are seen by managers (and by whoever logged or owns them). */
    public function scopeVisibleTo(Builder $q, User $user): void
    {
        if ($user->isClient()) {
            $q->where('issues.organization_id', $user->organization_id ?? 0);
        } elseif (! $user->allows('all_projects')) {
            $q->where(function ($w) use ($user) {
                $w->whereHas('project', fn ($p) => $p->visibleTo($user))
                    ->orWhere(function ($n) use ($user) {
                        $n->whereNull('issues.project_id');
                        if (! $user->allows('manage')) {
                            $n->where(fn ($o) => $o->where('issues.created_by', $user->id)->orWhere('issues.owner_id', $user->id));
                        }
                    });
            });
        }
    }
}
