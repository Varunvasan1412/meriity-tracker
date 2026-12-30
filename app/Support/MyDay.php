<?php

namespace App\Support;

use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Collection;

/** One person's work, sorted into the sections of My day. The morning email uses the same lists. */
class MyDay
{
    public readonly Collection $focus;

    public readonly Collection $recent;

    public readonly Collection $upcoming;

    public readonly Collection $later;

    public readonly Collection $waiting;

    public readonly Collection $backlog;

    public readonly int $overdue;

    /** How many of the focus tasks can't wait: late, due today, critical or already started. */
    public readonly int $must;

    public function __construct(public readonly User $me)
    {
        $today = Dates::today();
        $mine = Priority::sort(Task::visibleTo($me)->live()->open()->where('assignee_id', $me->id)->with('project.organization', 'dependencies', 'dependents')->get());
        $due = fn ($t) => $t->due_date?->format('Y-m-d');
        $byDate = fn (Collection $c) => $c->sortBy(fn ($t) => [$due($t) ?? '9999', $t->priority, $t->id])->values();

        $waiting = $mine->filter(fn ($t) => in_array($t->status, ['blocked', 'client_review', 'under_review'], true)
            || $t->dependencies->contains(fn ($d) => $d->status !== 'completed'));
        $active = $mine->diff($waiting)->reject(fn ($t) => $t->status === 'backlog');
        // Each task is listed once: focus first, then other new arrivals, then by date.
        $must = $active->filter(fn ($t) => ($due($t) && $due($t) <= $today) || $t->priority === 0 || in_array($t->status, ['in_progress', 'changes_requested'], true))->values();
        $this->must = $must->count();
        // On a quiet day the list goes on with what is next, so there is always something to pick up.
        $ids = $must->concat($active->diff($must)->take(max(0, 6 - $must->count())))->pluck('id');
        $this->focus = $active->whereIn('id', $ids)->values(); // keeps the suggested or chosen order
        $this->recent = $active->diff($this->focus)->filter(fn ($t) => $t->assigned_at && $t->assigned_at->gt(now()->subDays(2)) && $t->created_by !== $me->id)->sortByDesc('assigned_at')->take(5)->values();
        $rest = $active->diff($this->focus)->diff($this->recent);
        $this->upcoming = $byDate($rest->filter(fn ($t) => $due($t) && $due($t) <= Dates::inDays(7)));
        $this->later = $byDate($rest->reject(fn ($t) => $due($t) && $due($t) <= Dates::inDays(7)));
        $this->waiting = $byDate($waiting);
        $this->backlog = $byDate($mine->where('status', 'backlog'));
        $this->overdue = $mine->filter->isOverdue()->count();
    }
}
